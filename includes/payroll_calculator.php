<?php
/**
 * Payroll Calculation Engine
 * محرك حسابات الرواتب
 */

require_once __DIR__ . '/functions.php';

class PayrollCalculator {
    
    private $employee;
    private $month;
    private $year;
    private $exchangeRate;
    
    public function __construct($employeeId, $month, $year) {
        ensureFamilyAllowanceDateColumns(); // 👨‍👩‍👧 مدّة التعويض العائلي «من ← إلى» تتركّب ذاتياً (2026-09-20)
        ensureUsdBaseFromSyColumn(); // 💵📅 «أساس الدولار يسري من سنة» يتركّب ذاتياً (2026-09-21)
        ensureBaseStepsColumn(); // 📅 تغييرات الأساس المؤرَّخة (2026-12-25)
        $stmt = getDB()->prepare("SELECT * FROM employees WHERE id = ? AND is_deleted = 0");
        $stmt->execute([$employeeId]);
        $this->employee = $stmt->fetch();
        
        if (!$this->employee) {
            throw new Exception("Employee not found");
        }
        
        $this->month = (int)$month;
        $this->year = (int)$year;
        $this->exchangeRate = getExchangeRate($month, $year);
        // 📅🔴 (2026-12-25 «لازم يكون دايما بداية للتاريخ») الأساس الساري بتاريخ هذا الشهر: شهر قبل تغيير مؤرَّخ ⇒ الأساس السابق
        $this->employee = empBaseAtMonth($this->employee, $this->month, $this->year);
    }
    
    /**
     * قيمة عمود من السلسلة لدرجة قد تكون كسرية (مثلاً 16.5).
     * نصف الدرجة = القيمة بين الدرجتين المتتاليتين (استيفاء خطّي).
     * يطبّق قانون مثل 223/2012 (+4½ درجة) بأمانة بدل تقريبه.
     */
    private function getScaleColumn($column, $grade) {
        $grade = (float)$grade;
        if ($grade < 1) $grade = 1;
        if ($grade > 52) $grade = 52;

        $low = (int)floor($grade);
        $high = (int)ceil($grade);
        $frac = $grade - $low;

        $allowed = ['new_grade_value', 'new_salary_2017'];
        if (!in_array($column, $allowed, true)) return 0; // حماية من حقن اسم العمود

        // إصدار السلسلة الساري بتاريخ شهر الراتب (دعم سلسلة جديدة «من تاريخ إلى تاريخ»)
        $asOf = sprintf('%04d-%02d-01', $this->year, $this->month);
        $vid = scaleVersionIdAsOf($asOf);
        $stmt = getDB()->prepare("SELECT grade, `$column` AS v FROM salary_scale_2017 WHERE version_id = ? AND grade IN (?, ?)");
        $stmt->execute([$vid, $low, $high]);
        $vals = [];
        foreach ($stmt->fetchAll() as $row) $vals[(int)$row['grade']] = (float)$row['v'];

        // الراتب يُحسب على **الدرجة الكاملة** دائماً (floor) — **لا استيفاء لنصف الدرجة**.
        // نصف الدرجة (.5) لا تعني نصف الراتب بين درجتين؛ تعني أنّ الدرجة الكاملة التالية
        // تنزل السنة القادمة. فهذه السنة يُدفع راتب الدرجة الكاملة الحالية (floor).
        return $vals[$low] ?? 0;
    }

    /**
     * Get grade value (scale value of current grade) in LBP
     * قيمة الدرجة الجديدة من السلسلة (تدعم الكسور)
     */
    private function getGradeValueLBP($grade) {
        return $this->getScaleColumn('new_grade_value', $grade);
    }

    /**
     * Get full salary from scale for a grade (يدعم الكسور)
     */
    private function getScaleSalaryLBP($grade) {
        return $this->getScaleColumn('new_salary_2017', $grade);
    }
    
    /**
     * Get bonus amount for a specific month
     */
    public $primeUsdLaw = 0; // 🧮 دولار القانون لإضافي الشهر (آخر حساب prime_fixe)
    private function getBonusForMonth($bonusType, $baseForPercent = 0) {
        $sy = $this->month >= 10 ? $this->year . '-' . ($this->year + 1) : ($this->year - 1) . '-' . $this->year;
        $stmt = getDB()->prepare("
            SELECT amount, currency, value_type, start_month, end_month
            FROM employee_bonuses
            WHERE employee_id = ? AND bonus_type = ? AND is_active = 1
              AND (school_year IS NULL OR school_year = ?)
        ");
        $stmt->execute([$this->employee['id'], $bonusType, $sy]);
        
        $total = 0;
        $pctSum = 0.0;   // 🧮 مجموع النسب المنطبقة على الشهر — تُدوَّر مرّة واحدة (45٪ + 5٪ = 50٪ بالضبط)
        while ($row = $stmt->fetch()) {
            // Check if month falls in period
            $start = $row['start_month'];
            $end = $row['end_month'];
            
            if ($start === null || $end === null) {
                // applies to all months
                $amount = (float)$row['amount'];
            } else {
                if ($start <= $end) {
                    if ($this->month < $start || $this->month > $end) continue;
                } else {
                    // wrap around year (e.g. start=10 end=3)
                    if ($this->month < $start && $this->month > $end) continue;
                }
                $amount = (float)$row['amount'];
            }
            
            // نسبة مئوية: قاعدة المستخدم (÷1500 رسمي ← نسبة ← داون دولار ← سعر السوق ← داون للمليون)
            // فتتحرّك مع الأساس/الدرجة تلقائياً. أو مبلغ ثابت (يُحوَّل للّيرة إن دولار — داون).
            // (2026-08-29، طلبه «إذا زدت 5٪ وما حطّيت 50»): النسب المتعدّدة لنفس الشهر تُجمَع أولاً ثم
            // تُطبَّق القاعدة مرّة واحدة على مجموعها — لا تدوير لكل سطر لحاله (كان يضيّع لغاية مليون).
            if (($row['value_type'] ?? 'amount') === 'percent') {
                $pctSum += $amount;
                continue;
            } elseif ($row['currency'] === 'USD') {
                $amount = usdToLbp($amount, $this->exchangeRate);
            }
            $total += $amount;
        }
        if ($pctSum > 0) $total += bonusPercentLbp($pctSum, $baseForPercent, $this->exchangeRate);
        // 🧮 دولار القانون للإضافي (يُخزَّن بعمود prime_fixe_usd_law ليقرأه كل البرنامج): 1,536 × 55٪ = 844 $
        if ($bonusType === 'prime_fixe') $this->primeUsdLaw = $pctSum > 0 ? extraPercentLawUsd($pctSum, $baseForPercent) : 0;
        return $total;
    }

    /**
     * مجموع تعويض النقل اليومي **المؤرّخ بالفترات** للشهر الحالي (employee_bonuses نوع transport_daily).
     * لكل فترة سارية للشهر: amount (قيمة يومية) × الأيام × الأسابيع، وتُحوَّل للّيرة إن كانت بالدولار.
     */
    private function getDailyTransportForMonth($days, $weeks) {
        $sy = $this->month >= 10 ? $this->year . '-' . ($this->year + 1) : ($this->year - 1) . '-' . $this->year;
        $stmt = getDB()->prepare("
            SELECT amount, currency, start_month, end_month
            FROM employee_bonuses
            WHERE employee_id = ? AND bonus_type = 'transport_daily' AND is_active = 1
              AND (school_year IS NULL OR school_year = ?)
        ");
        $stmt->execute([$this->employee['id'], $sy]);
        $total = 0;
        while ($row = $stmt->fetch()) {
            $start = $row['start_month']; $end = $row['end_month'];
            if ($start !== null && $end !== null) {
                if ($start <= $end) { if ($this->month < $start || $this->month > $end) continue; }
                else { if ($this->month < $start && $this->month > $end) continue; }
            }
            // ⛽📅 (2026-11-14) قيمة النقل اليومي بالقانون تتغيّر شهرياً (سعر البنزين): سطر الليرة الذي يتبع القانون يأخذ قيمة شهره من الجدول
            $dailyAmt = (float)$row['amount'];
            if ($row['currency'] !== 'USD') $dailyAmt = transportDailyEffective($dailyAmt, (int)$this->month, (int)$this->year, (int)($this->employee['school_id'] ?? 0), transportCatOfType((string)($this->employee['employee_type'] ?? '')));
            $monthly = $dailyAmt * $days * $weeks;
            if ($row['currency'] === 'USD') $monthly = usdToLbp($monthly, $this->exchangeRate);
            $total += $monthly;
        }
        return $total;
    }

    /**
     * الدرجة (الإشلون) السارية لتاريخ معيّن من سجلّ الدرجات.
     * يعيد null إذا لا يوجد أي حدث درجة قبل/عند التاريخ.
     */
    private function gradeAsOf($asOfDate) {
        $stmt = getDB()->prepare(
            "SELECT grade_after FROM employee_grade_history
             WHERE employee_id = ? AND grade_after >= 1 AND change_date <= ?
             ORDER BY change_date DESC, id DESC LIMIT 1"
        );
        $stmt->execute([$this->employee['id'], $asOfDate]);
        $g = $stmt->fetchColumn();
        return ($g === false || $g === null) ? null : (float)$g;
    }

    /** الدرجة التي كان عليها الأستاذ **قبل أول حدث مسجّل** (grade_before لأقدم حدث، أو null). */
    private function earliestGradeBefore() {
        $stmt = getDB()->prepare("SELECT grade_before FROM employee_grade_history WHERE employee_id = ? ORDER BY change_date ASC, id ASC LIMIT 1");
        $stmt->execute([$this->employee['id']]);
        $g = $stmt->fetchColumn();
        return ($g === false || $g === null) ? null : (float)$g;
    }

    /** تاريخ آخر حدث درجة في السجلّ (أو null). */
    private function latestGradeEventDate() {
        $stmt = getDB()->prepare("SELECT MAX(change_date) FROM employee_grade_history WHERE employee_id = ? AND grade_after >= 1");
        $stmt->execute([$this->employee['id']]);
        $d = $stmt->fetchColumn();
        return $d ?: null;
    }

    /**
     * احتساب أساس الراتب + الدرجة (التدرّج) **تراكمياً حسب التاريخ**، بالليرة.
     * يعيد [base, echelon, effectiveGrade] حيث base + echelon = راتب الشهر.
     *
     * المبدأ (مطابق لمثال «مثل 2»): الراتب يتراكم سنةً بعد سنة. لكل شهر:
     *   - الدرجة السارية = آخر درجة في السجلّ مفعولها ≤ هذا الشهر (يحترم
     *     مواعيد 1/10 للعادية و1/1 للاستثنائية، فيتغيّر الراتب في وقته).
     *   - أساس الراتب  = راتب السلسلة عند الدرجة التي كان عليها **قبل بداية
     *     هذه السنة الدراسية** (أي ما تراكم سابقاً) — يكبر كل سنة.
     *   - الدرجة/التدرّج = راتب السلسلة عند الدرجة السارية − الأساس
     *     (= ما اكتسبه من درجات **هذه السنة فقط**، وليس مجموع كل الدرجات).
     * إن لم يوجد سجلّ درجات: يُعتمد النموذج الافتراضي (درجة الدخول → الحالية).
     *
     * للمتعاقد والموظف: راتب مباشر، بلا تدرّج. اتفاق USD>0 للملاك يتجاوز السلسلة.
     */
    private function calculateBaseAndEchelon() {
        $emp = $this->employee;

        if ($emp['employee_type'] === 'enseignant_titulaire') {
            // اتفاق خاص بالدولار يتجاوز السلسلة (دولار←ليرة بلا فراطات: تدوير لتحت)
            if ($emp['salary_input_mode'] === 'direct_usd' && (float)$emp['base_salary_usd'] > 0 && usdBaseAppliesForMonth($emp, (int)$this->month, (int)$this->year)) { // 📅 قبل سنة سريانه ⇒ السلسلة
                return [usdToLbp($emp['base_salary_usd'], $this->exchangeRate), 0.0, (float)$emp['current_grade']];
            }
            // اتفاق خاص بالليرة يتجاوز السلسلة
            if ($emp['salary_input_mode'] === 'direct_lbp' && (float)$emp['contract_salary_lbp'] > 0) {
                return [(float)$emp['contract_salary_lbp'], 0.0, (float)$emp['current_grade']];
            }
            $percent = ($emp['salary_input_mode'] === 'percent_of_lbp')
                ? ((float)$emp['base_salary_lbp_percent'] / 100)
                : 1.0;
            // حماية: الأستاذ الملاك يخضع للسلسلة كاملةً. نسبة 0 (أو غير محدّدة) = 100%
            // وإلا يطلع الأساس صفراً (كان السبب أن دنيا/رامونا انخزنوا بنسبة 0%).
            if ($percent <= 0) $percent = 1.0;

            // قاعدة المستخدم: الدرجة تظهر في **شهر مفعولها فقط**، والأشهر التالية تنضمّ
            // لأساس الراتب. لذلك الأساس = راتب السلسلة عند الدرجة في **نهاية الشهر السابق**،
            // والدرجة (التدرّج) = ما اكتُسب **هذا الشهر فقط** (= 0 في الأشهر الساكنة).
            // ملاحظة: المجموع (أساس + درجة) = راتب السلسلة عند الدرجة السارية، لا يتغيّر؛
            // فالصافي والضمان والضريبة تبقى كما هي — يتغيّر التوزيع فقط على الكشف.
            $asOf = sprintf('%04d-%02d-01', $this->year, $this->month);
            $beforeSY = date('Y-m-d', strtotime($asOf . ' -1 day')); // آخر يوم بالشهر السابق

            $effGrade   = $this->gradeAsOf($asOf);
            $startGrade = $this->gradeAsOf($beforeSY);
            $latest     = $this->latestGradeEventDate();
            $cg         = (float)$emp['current_grade'];

            // الدرجة الحالية (التي يحدّدها المستخدم) هي المرجع للفترة بعد آخر حدث مسجّل:
            // إذا كان السجلّ ناقصاً ولم يصل للدرجة الحالية، نعتمد الدرجة الحالية.
            if ($effGrade === null) {
                $effGrade = $cg;
            } elseif ($latest !== null && $asOf >= $latest && $cg > $effGrade) {
                $effGrade = $cg;
            }
            if ($startGrade === null) {
                // لا حدث قبل هذا الشهر. الدرجة الراسخة = grade_before لأقدم حدث مسجّل
                // (الدرجة التي بلغها سابقاً قبل بدء السجلّ) — هكذا لا يُلَمّ فرق درجات
                // السنوات الماضية دفعةً واحدة في تشرين الأول (حالة برنار زغيب: 19 ثابتة).
                // أما إن كان أقدم حدث هو الترسيم نفسه (grade_before < 1) فالأساس = درجة الدخول.
                $earliestBefore = $this->earliestGradeBefore();
                if ($earliestBefore !== null && $earliestBefore >= 1) {
                    $startGrade = min($earliestBefore, $effGrade);
                } else {
                    $startGrade = min((float)$emp['starting_grade'], $effGrade);
                    if ($startGrade < 1) $startGrade = $effGrade;
                }
            } elseif ($latest !== null && $beforeSY >= $latest && $cg > $startGrade) {
                $startGrade = $cg;
            }
            if ($startGrade > $effGrade) $startGrade = $effGrade;

            // 🔴 قاعدة نصف الدرجة (.5): الراتب دائماً على الدرجة الكاملة (floor) — getScaleSalaryLBP
            // يعتمد floor داخلياً، فنصف الدرجة وحده لا يُظهر تدرّجاً (أساس ثابت وقيمة درجة 0).
            // أما إذا ارتفعت الدرجة الكاملة نفسها هذا الشهر (كدرجات كانون الاستثنائية 19.5→23.5)
            // فالفرق يظهر بعمود «قيمة الدرجة» ثم ينضمّ للأساس الأشهر التالية — لا يُدمج بالأساس دغري.
            // (كان هنا early-return يُرجِع تدرّج 0 لكل درجة كسرية فيبلع درجات كانون بالكشوف — أُزيل بطلب المستخدم p1.)
            $base    = $this->getScaleSalaryLBP($startGrade) * $percent;
            $current = $this->getScaleSalaryLBP($effGrade)   * $percent;
            $echelon = max(0, $current - $base);
            return [$base, $echelon, $effGrade];
        }

        // متعاقد / موظف: راتب مباشر فقط، بلا سلسلة ولا تدرّج (الموظف يخضع لقانون
        // العمل بحدّ أدنى يدوي «من تاريخ إلى تاريخ»، وليس لسلسلة الرتب والرواتب).
        // ⚖️ (2026-09-18) الموظف الإداري على «قانون العمل»: الأساس = الحد الأدنى للأجور الساري بتاريخ الشهر (يتغيّر تلقائياً مع القانون)
        if (isLaborLawSalary($emp)) {
            return [(float)laborLawMinWage((int)$this->month, (int)$this->year), 0.0, (float)$emp['current_grade']];
        }
        // 💵📅 (2026-09-21) أساس الدولار «يسري من سنة دراسية»: الأشهر قبلها = الراتب المتفق عليه بالليرة (كشوف عبرا القديمة لا تُخرَّب بإعادة الحساب)
        if (usdBaseAppliesForMonth($emp, (int)$this->month, (int)$this->year)) {
            return [usdToLbp($emp['base_salary_usd'], $this->exchangeRate), 0.0, (float)$emp['current_grade']];
        }
        // أي وضع آخر (direct_lbp أو ضبط خاطئ على «السلسلة») = الراتب المتفق عليه بالليرة مباشرةً.
        return [(float)$emp['contract_salary_lbp'], 0.0, (float)$emp['current_grade']];
    }
    
    /**
     * Calculate income tax based on tax brackets
     * حساب ضريبة الدخل التصاعدية
     */
    private function calculateIncomeTax($annualTaxableBase) {
        if ($annualTaxableBase <= 0) return 0;
        
        // Get family deduction — المصدر الوحيد familyDeductionAnnual (2026-08-06):
        // يحترم زرّ «تطبيق التنزيل العائلي» بملفه (مطفأ ⇒ 0) + «الزوج/الزوجة يعمل» ⇒
        // تُحذف زيادة الزوج (يبقى الشخصي + الأولاد) — نفس ما تعرضه كل الكشوف والتصاريح.
        $asOfDed = $this->year . '-' . str_pad($this->month, 2, '0', STR_PAD_LEFT) . '-01';
        $familyDeduction = (float)familyDeductionAnnual(
            $this->employee['social_status'] ?? '',
            $this->employee['spouse_works'] ?? 0,
            $this->employee['apply_family_deduction'] ?? 1,
            $asOfDed,
            $this->employee['grant_spouse_addition'] ?? 0,
            $this->employee['grant_children_addition'] ?? 0,
            (int)($this->employee['id'] ?? 0) // 📅 أتمتة الـ18 وتاريخ عمل الزوج (2026-08-23)
        );
        
        // Apply deduction
        $taxableAfterDeduction = max(0, $annualTaxableBase - $familyDeduction);
        if ($taxableAfterDeduction <= 0) return 0;
        
        // الشطور — المصدر الوحيد lawIncomeTaxAnnual (2026-09-10): أحدث مجموعة سارية فقط، نفس الحلقة
        // التي تفحص بها قاعدة «الضريبة المخزّنة ≠ القانون» (expectedMonthlyTax) فلا يختلف رقم عن رقم
        return lawIncomeTaxAnnual(getDB(), $taxableAfterDeduction, $asOfDed);
    }
    
    /**
     * مكوّنات العلاوات لشهر الحساب: [الأجر الإضافي prime_fixe، المكافأة aide، النقل الكامل].
     * مصدر واحد للمنطق: يستعمله calculate() للمُعَدّين (ملاك/أساس>0)،
     * وoverlayStoredYearBonuses() للمنقولين بصفوف مخزّنة — كي لا يختلف الحساب بين المسارين.
     */
    public function bonusComponents($basePlusEchelon = 0) {
        $emp = $this->employee;
        $primeFixe = $this->getBonusForMonth('prime_fixe', $basePlusEchelon);
        $aideComp = $this->getBonusForMonth('aide_complementaire', $basePlusEchelon);
        $transportComp = $this->getBonusForMonth('transport_complement', $basePlusEchelon);
        // أيام الحضور والأسابيع (مشتركة للنقل اليومي الثابت والمؤرّخ بالفترات)
        $tDays = (float)($emp['transport_days_per_week'] ?? 0);
        if ($tDays <= 0) $tDays = (float)($emp['days_per_week'] ?? 0);
        $tWeeks = (float)($emp['transport_weeks'] ?? 0);
        if ($tWeeks <= 0) $tWeeks = 4;
        // (أ) تعويض النقل اليومي الثابت (عمود الموظف، قيمة واحدة كل السنة): اليومي × الأيام × الأسابيع.
        $tDaily = (float)($emp['transport_daily_amount'] ?? 0);
        if ($tDaily > 0) {
            if (($emp['transport_daily_currency'] ?? 'LBP') !== 'USD') $tDaily = transportDailyEffective($tDaily, (int)$this->month, (int)$this->year, (int)($emp['school_id'] ?? 0), transportCatOfType((string)($emp['employee_type'] ?? ''))); // ⛽📅 قيمة الشهر بالقانون
            $dailyMonthly = $tDaily * $tDays * $tWeeks;
            if (($emp['transport_daily_currency'] ?? 'LBP') === 'USD') $dailyMonthly = usdToLbp($dailyMonthly, $this->exchangeRate);
            $transportComp += $dailyMonthly;
        }
        // (ب) تعويض النقل اليومي **المؤرّخ بالفترات** (employee_bonuses نوع transport_daily): يتغيّر
        // خلال السنة. لكل فترة سارية للشهر: القيمة اليومية × الأيام × الأسابيع (تُحوَّل إن دولار).
        $transportComp += $this->getDailyTransportForMonth($tDays, $tWeeks);
        // ✍️ (2026-08-25) قانون أشهر النقل: للأساتذة النقل من تشرين الأول لحزيران ضمناً (9 أشهر،
        // نافذة قابلة للتعديل بالإعدادات، سارية من 2026-2027) — خارجها لا تعويض نقل إطلاقاً.
        // الموظف الإداري يداوم الصيف فلا تنطبق عليه. (transportMonthActive بfunctions.php)
        $syTr = $this->month >= 10 ? $this->year . '-' . ($this->year + 1) : ($this->year - 1) . '-' . $this->year;
        if (!transportMonthActive((int)$this->month, (string)($emp['employee_type'] ?? ''), $syTr)) $transportComp = 0;
        return [$primeFixe, $aideComp, $transportComp];
    }

    /**
     * Main calculation
     */
    public function calculate() {
        // === 1. أساس الراتب + الدرجة (تراكمي حسب تاريخ الشهر، من سلسلة 2017) ===
        [$baseSalary, $echelonValue, $effectiveGrade] = $this->calculateBaseAndEchelon();
        // === 3. Suppléments ===
        [$primeFixe, $aideComp, $transportComp] = $this->bonusComponents($baseSalary + $echelonValue);
        return $this->computeFrom($baseSalary, $echelonValue, $effectiveGrade, $primeFixe, $aideComp, $transportComp);
    }

    /**
     * 🧮 (2026-09-17) قلب المحرّك من الأساس والمكوّنات إلى المحسومات والصافي والمستحق وحصص المؤسسة — المصدر الواحد.
     * يستعمله calculate() (الأساس من السلسلة/الإعداد) **و**مسار «المنقولين» overlayStoredYearBonuses بأساسهم المخزّن
     * حين تتغيّر إضافاتهم (كريستوف شلهوب تموز 2027: صار الإضافي 0 وبقيت حسومات 4,130,000 وصافي 0 — الأرقام ما كانت تركب).
     */
    public function computeFrom($baseSalary, $echelonValue, $effectiveGrade, $primeFixe, $aideComp, $transportComp) {
        $emp = $this->employee;
        $basePlusEchelon = $baseSalary + $echelonValue;
        $extra = 0; // can be customized
        // عمودان مستقلان بالخضوع (بطلب المستخدم): «الأجر الإضافي» = extra + prime_fixe (فلاغ *_includes_extra)،
        // «مكافأة ومساعدة» = aide_complementaire (فلاغ *_includes_prime_aide). كلٌّ يدخل القاعدة بزرّه الأخضر المستقل.
        $extraWage = $extra + $primeFixe;          // الأجر الإضافي
        $primeAideTotal = $primeFixe + $aideComp;  // الإجمالي (للراتب الشامل gross فقط)
        
        // === 4. Build deduction bases ===
        // 🚪 تواريخ الترك الجزئية (2026-09-18 «حسب موضوع الترك بيصير»): ترك الضمان يوقف الضمان من الشهر التالي،
        // ترك المالية يوقف الضريبة، ترك الصندوق يوقف صندوق التعويضات — والراتب والاسم يكمّلان (الترك من الكل وحده يوقفهما).
        $subjTax  = monthSubjectTo($emp, 'finance', (int)$this->year, (int)$this->month);
        $subjCnss = monthSubjectTo($emp, 'cnss',    (int)$this->year, (int)$this->month);
        $subjEoc  = monthSubjectTo($emp, 'eoc',     (int)$this->year, (int)$this->month);
        // Tax base
        $taxBase = 0;
        if ($emp['tax_subject'] && $subjTax) {
            $taxBase = $baseSalary;
            if ($emp['tax_includes_echelon']) $taxBase += $echelonValue;
            if ($emp['tax_includes_extra']) $taxBase += $extraWage;       // الأجر الإضافي
            if ($emp['tax_includes_prime_aide']) $taxBase += $aideComp;   // مكافأة ومساعدة
        }
        
        // CNSS base
        $cnssBase = 0;
        if ($emp['cnss_subject'] && $subjCnss) {
            $cnssBase = $baseSalary;
            if ($emp['cnss_includes_echelon']) $cnssBase += $echelonValue;
            if ($emp['cnss_includes_extra']) $cnssBase += $extraWage;       // الأجر الإضافي
            if ($emp['cnss_includes_prime_aide']) $cnssBase += $aideComp;   // مكافأة ومساعدة
        }
        
        // EOC base (only for titulaire)
        $eocBase = 0;
        if ($emp['eoc_subject'] && $subjEoc && $emp['employee_type'] === 'enseignant_titulaire') {
            $eocBase = $baseSalary;
            if ($emp['eoc_includes_echelon']) $eocBase += $echelonValue;
            if ($emp['eoc_includes_extra']) $eocBase += $extraWage;       // الأجر الإضافي
            if ($emp['eoc_includes_prime_aide']) $eocBase += $aideComp;   // مكافأة ومساعدة
        }
        
        // === بلوغ سنّ الـ64 (تقاعد) مع الإبقاء على العمل ===
        // إذا بلغ الموظف/الأستاذ 64 سنة (اعتباراً من نهاية شهر الراتب) وقرّرت الإدارة إبقاءه
        // (keep_working_past_64=1) تُوقَف محسومات التقاعد اعتباراً من ذلك الشهر فصاعداً:
        //   • الموظف (employe): تُوقَف حصّة نهاية الخدمة ٨.٥٪ (المدرسة).
        //   • الأستاذ الملاك: يُوقَف صندوق التعويضات ٦٪ عنه وعن المدرسة (+ حسم الدرجة/نصف الراتب).
        // الإعفاء مشروط ببلوغ 64 في ذلك الشهر تحديداً، فالأشهر السابقة (قبل 64) تبقى محسوماتها كاملة.
        // ⚖️ (2026-09-26 «الموظف الخاضع لقانون العمل وصار عمره 64 وبعده يشتغل ما بيخضع لتعويض نهاية الخدمة»):
        //    للموظف (employe) الإعفاء من ٨.٥٪ **تلقائي بالقانون** من شهر بلوغه 64 بلا أي قرار/مفتاح — فلا يُعدّ ولا يُصرَّح عنه
        //    بفرع نهاية الخدمة بالضمان (الشهري/الفصلي/التسوية/الاسمي تقرأ الاشتراك المخزّن = 0). الأستاذ الملاك يبقى بقرار الإبقاء (keep_working_past_64).
        $past64Titulaire = false; $past64Employe = false;
        $endOfMonth = date('Y-m-t', strtotime(sprintf('%04d-%02d-01', $this->year, $this->month)));
        $ageEnd = ageOnDate($emp['birth_date'] ?? '', $endOfMonth);
        $past64Employe = employeExemptEos64($emp, (int)$this->month, (int)$this->year); // المصدر الواحد
        // ⚖️ (2026-11-26 «بس يصير 64 ببطّل في حسم صندوق تعويضات حتى لو بقي الأستاذ بالمدرسة — ما في داعي تسألني»): للأستاذ الملاك أيضاً **تلقائي بالقانون** بلا قرار/مفتاح.
        $past64Titulaire = titulaireExemptEoc64($emp, (int)$this->month, (int)$this->year); // المصدر الواحد

        // === 5. Calculate deductions ===
        // تطبيق الحد الأدنى/الأقصى للأجر الخاضع لكل فرع (جدول cnss_brackets، حسب تاريخ الشهر).
        // لكل فرع حدوده الخاصة، لذلك نشتقّ أساساً خاضعاً مستقلاً لكل فرع.
        $cnssReg = cnssRegimeOfType($emp['employee_type'] ?? '');   // ⚖️ 15/12/2026: فرع المرض والأمومة — نسبة وسقف قانون صاحب الراتب (العمل / المعلمين)
        $maladieBase = clampCnssBase($cnssBase, 'maladie_maternite', $this->month, $this->year, $cnssReg);
        $famBase     = clampCnssBase($cnssBase, 'allocations_familiales', $this->month, $this->year);
        $finBase     = clampCnssBase($cnssBase, 'fin_de_service', $this->month, $this->year);
        $eocBase     = clampCnssBase($eocBase, 'eoc', $this->month, $this->year);
        // بلغ 64 وأبقيناه (ملاك): يُصفَّر أساس صندوق التعويضات → يُوقَف الحسم عنه (caisseAmount)
        // وعن المدرسة (schoolEoc) تلقائياً.
        if ($past64Titulaire) $eocBase = 0;

        // النِّسَب مؤرّخة: تُقرأ القيمة السارية بتاريخ شهر الراتب (rate_history)
        $cnssRate = getRateAsOfReg('cnss_employee_rate', $cnssReg, $this->month, $this->year, 3) / 100;
        $eocRate = getRateAsOf('eoc_employee_rate', $this->month, $this->year, 6) / 100;

        // 🌍⚖️ (2026-11-16) فروع الضمان بالملف (مضوّى/مطفأ — تلقائياً حسب القانون أو باختياره): المصدر الواحد cnssBranchOn
        $brMaladie = cnssBranchOn($emp, 'maladie'); $brFamily = cnssBranchOn($emp, 'family'); $brEos = cnssBranchOn($emp, 'eos');
        $cnssAmount = $brMaladie ? $maladieBase * $cnssRate : 0;
        $caisseAmount = $eocBase * $eocRate;

        // درجة / نصف راتب → اشتراك صندوق التعويضات لمرّة واحدة عند حدث درجة هذا الشهر:
        // شهر الترسيم = نصف الراتب + الدرجة العادية الفورية؛ شهر الترقية = قيمة الدرجة. للملاك الخاضع للصندوق فقط.
        $eocGradeDeduction = 0;
        if ($emp['eoc_subject'] && $subjEoc && $emp['employee_type'] === 'enseignant_titulaire' && !$past64Titulaire) {
            $mStart = sprintf('%04d-%02d-01', $this->year, $this->month);
            $mEnd   = date('Y-m-t', strtotime($mStart));
            $evStmt = getDB()->prepare("SELECT grade_before, grade_after, reason FROM employee_grade_history WHERE employee_id = ? AND change_date BETWEEN ? AND ?");
            $evStmt->execute([$emp['id'], $mStart, $mEnd]);
            $hasTit = false;
            foreach ($evStmt->fetchAll() as $ev) {
                if ($ev['reason'] === 'titularization') { $hasTit = true; continue; } // 0→درجة الدخول ليست «درجة»
                $inc = $this->getScaleSalaryLBP($ev['grade_after']) - $this->getScaleSalaryLBP($ev['grade_before']);
                if ($inc > 0) $eocGradeDeduction += $inc;
            }
            if ($hasTit) $eocGradeDeduction += $basePlusEchelon / 2; // نصف الراتب عند الترسيم
            // 🏛️½ (2026-11-16 خيار المدرسة/الأستاذ) مع نصف الأساسي: نصف الأجر الإضافي بشهر دخول الملاك — مطفأ افتراضياً (eocHalfExtraOn)
            $halfExtraOn = eocHalfExtraOn($emp, (int)$this->month, (int)$this->year);
            if ($hasTit && $halfExtraOn) $eocGradeDeduction += $extraWage / 2;
            // 🧾 (2026-10-12 طلبه «خيار بملف الأستاذ: أنا بحدّد السنة وبينحسم نصف الراتب بشهر ت1 لصندوق التعويضات متل القانون»)
            //    اختياري بالكامل: لا يعمل إلا إذا حدّد المستخدم سنة بالملف (eoc_half_salary_year)؛ تشرين الأول من تلك السنة فقط؛
            //    النصف من الأساس + الدرجة بلا إضافي (متل الترسيم)؛ لا يُحسم مرّتين إذا صادف شهر ترسيم.
            if (!$hasTit && $this->month === 10 && !empty($emp['eoc_half_salary_year']) && (int)$emp['eoc_half_salary_year'] === (int)$this->year) {
                $eocGradeDeduction += $basePlusEchelon / 2;
                if ($halfExtraOn) $eocGradeDeduction += $extraWage / 2;   // 🏛️½ نفس الخيار للسنة المختارة يدوياً بالملف
            }
        }

        // === 6. Income Tax ===
        // اشتراك صندوق التعويضات (٦٪ + درجة/نصف راتب) معفى من ضريبة الدخل ⇒ يُنزَّل من الأساس الخاضع.
        $taxBase = max(0, $taxBase - $caisseAmount - $eocGradeDeduction);
        // 🔴 القاعدة الرسمية (دليل وزارة المالية ص55 — طُبّقت 2026-08-06 بطلب المستخدم
        // «كل شي حسب القوانين اللبنانية»): «يجري تجزئة التنزيل العائلي وشطور الضريبة
        // بالنسبة إلى مدة العمل» — كل شهر معمول يستحق 1/12 من التنزيل السنوي و1/12 من
        // الشطور مهما كان عدد أشهر دفعه. التطبيق: أساس الشهر يُسنوَن ×12 وتُحسب الضريبة
        // السنوية (بالتنزيل الكامل والشطور الكاملة) ثم تُقسم ÷12 = ضريبة الشهر المعمول.
        // فمن يعمل 10 أشهر يدفع 10 حصص شهرية = 10/12 من السنوية تلقائياً (لا ×10/÷10
        // كما كان — ذلك أعطاه التنزيل السنوي كاملاً وشطور سنة كاملة عن 10 أشهر خطأً).
        $annualTaxable = $taxBase * 12;
        $annualTax = $this->calculateIncomeTax($annualTaxable);
        $monthlyTax = $annualTax / 12;

        // === 7. Family Allowances (NOT subject to any deduction) ===
        // 🔵 خيارا الملف (2026-08-06): «احتساب تعويض الزوج/الزوجة» و«احتساب تعويض الأولاد» + الزوج/الزوجة يعمل ⇒ لا تعويض زوجة.
        // 👨‍👩‍👧 (2026-09-20) المصدر الواحد familyAllowanceForMonth: الفئة (المتعاقد لا يستحقّ — قانون المعلمين) + المدّة
        //    «من شهر ← إلى شهر» بملفه + الزرّان + الزوج العامل ⇒ لا تعويض زوج **والأولاد كاملاً — لا يُقسَّم**
        //    (القانون بلسانه: «التعويض العائلي ما بينقسم بين الزوج والزوجة؛ يلي بينقسم هو تنزيل الأولاد بالضريبة») —
        //    يبطل تنصيف 2026-08-06. نفس الدالة يستعملها مسار المنقولين وتقرير المخالفات.
        $familyAllowance = familyAllowanceForMonth($emp, (int)$this->month, (int)$this->year);

        // === 8. Totals ===
        // 🔴 «بدون فراطات — داون» (طلبه 2026-09-04: «بس يطلع الراتب الصافي فيه كسور كمان عملو داون»):
        // كل محسوم يُنزَّل لتحت (floor) أولاً، ثم المجموع = جمع المحسومات المنزَّلة، والصافي = الإجمالي − المجموع،
        // والمستحق = الصافي + العائلي + النقل — فكل الأرقام صحيحة وتركب على بعضها بالمليم (لا round نصفي).
        // «المحسومات القانونية ما بتتغير» (قوله بعدها): المحسومات تبقى بحسابها القانوني كما كانت (round)،
        // والمجموع = جمعها كما تُعرض، والصافي = الإجمالي − المجموع (داون)، والمستحق = الصافي + العائلي + النقل.
        $cnssAmount        = round($cnssAmount);
        $caisseAmount      = round($caisseAmount);
        $monthlyTax        = round($monthlyTax);
        $eocGradeDeduction = round($eocGradeDeduction);
        $familyAllowance   = floor($familyAllowance);
        $transportComp     = floor($transportComp);
        $totalRetenues = $cnssAmount + $caisseAmount + $monthlyTax + $eocGradeDeduction;
        $grossEarnings = floor($basePlusEchelon) + floor($extra) + floor($primeAideTotal);
        // 🔴 قراره (2026-11-15 «نعم» — ألغى قرار 2026-09-04 «للألف»): الصافي بالليرة كما هو = الإجمالي − مجموع المحسومات
        // (57,560,000 − 5,625,228 = 51,934,772 كبرنامجه القديم) — لا تنزيل ولا تدوير؛ والمستحق = الصافي + العائلي + النقل.
        $netSalary = $grossEarnings - $totalRetenues;
        $totalDue = floor($netSalary + $familyAllowance + $transportComp);
        
        // === 9. Employer charges (نِسَب مؤرّخة + أسس محدودة بالحدود لكل فرع) ===
        $schoolCnss = $brMaladie ? $maladieBase * (getRateAsOfReg('cnss_employer_rate', $cnssReg, $this->month, $this->year, 8) / 100) : 0;
        $schoolEoc = ($emp['employee_type'] === 'enseignant_titulaire')
            ? $eocBase * (getRateAsOf('eoc_employer_rate', $this->month, $this->year, 6) / 100)
            : 0;
        $schoolFamilyComp = ($emp['employee_type'] === 'employe' && $brFamily)
            ? $famBase * (getRateAsOf('family_compensation_rate', $this->month, $this->year, 6) / 100)
            : 0;
        $schoolEndOfService = ($emp['employee_type'] === 'employe' && !$past64Employe && $brEos) // غير اللبناني: لا نهاية خدمة (المادة 9)
            ? $finBase * (getRateAsOf('end_of_service_rate', $this->month, $this->year, 8.5) / 100)
            : 0;
        
        return [
            'employee_id' => $emp['id'],
            'school_id' => $emp['school_id'], // ربط الراتب بمدرسة الموظف
            'month' => $this->month,
            'year' => $this->year,
            // السنة الدراسية: تشرين الأول (10) → أيلول (9). أيلول يتبع السنة التي بدأت تشرين الأول السابق.
            'school_year' => $this->month >= 10 ? $this->year . '-' . ($this->year + 1) : ($this->year - 1) . '-' . $this->year,
            'grade_at_month' => $effectiveGrade,
            
            // Salary
            'base_salary_lbp' => floor($baseSalary),
            'echelon_value_lbp' => floor($echelonValue),
            'base_plus_echelon_lbp' => floor($basePlusEchelon),
            'extra_lbp' => floor($extra),
            'prime_fixe_lbp' => floor($primeFixe),
            'prime_fixe_usd_law' => (int)$this->primeUsdLaw,
            'aide_complementaire_lbp' => floor($aideComp),
            'transport_complement_lbp' => (int)$transportComp,
            
            // Deductions
            'echelon_to_caisse_lbp' => floor($emp['eoc_includes_echelon'] ? $echelonValue : 0),
            'caisse_amount_lbp' => (int)$caisseAmount,
            'eoc_grade_lbp' => (int)$eocGradeDeduction,
            'cnss_amount_lbp' => (int)$cnssAmount,
            'taxable_base_lbp' => floor($taxBase),
            'income_tax_lbp' => (int)$monthlyTax,
            'total_retenues_lbp' => (int)$totalRetenues,
            
            // Result
            'net_salary_lbp' => (int)$netSalary,
            'family_allowance_lbp' => (int)$familyAllowance,
            'transport_lbp' => (int)$transportComp,
            'total_due_lbp' => (int)$totalDue,
            
            // Exchange rate
            'exchange_rate' => $this->exchangeRate,
            'net_salary_usd' => round($netSalary / $this->exchangeRate, 2),
            'total_due_usd' => round($totalDue / $this->exchangeRate, 2),
            
            // Employer charges
            'school_cnss_8_lbp' => floor($schoolCnss),
            'school_eoc_6_lbp' => floor($schoolEoc),
            'school_family_comp_6_lbp' => floor($schoolFamilyComp),
            'school_end_of_service_8_5_lbp' => floor($schoolEndOfService),
            
            'is_calculated' => 1,
            'calculated_at' => date('Y-m-d H:i:s')
        ];
    }
    
    /**
     * Save calculation to database
     */
    public function calculateAndSave() {
        // 🎓 صمام المرسَّم من متعاقد (2026-09-13): سنواته **قبل** سنة ترسيمه (cadre_from_sy) كانت رواتب متعاقد مخزّنة —
        // لا يُعاد حسابها بمحرّك الملاك من أي مسار (إعادة حساب كل السنين/فتح سنة قديمة/شفاء) حتى لا تُستبدَل بالسلسلة.
        $cfs = (string)($this->employee['cadre_from_sy'] ?? '');
        if (preg_match('/^(\d{4})-\d{4}$/', $cfs, $cm)) {
            $rowRankC = ($this->month >= 10) ? $this->year : $this->year - 1;
            if ($rowRankC < (int)$cm[1]) return $this->calculate(); // بلا أي حفظ — سنة كان فيها متعاقداً
        }
        // 🔁 (2026-11-27) العكس: سنة كان فيها ملاكاً ثم صار متعاقداً (contract_from_sy) — رواتبها مدفوعة كملاك، لا يُعاد حسابها بمحرّك المتعاقد
        $rowRankK = ($this->month >= 10) ? $this->year : $this->year - 1;
        if (empYearBeforeContract($this->employee, sprintf('%04d-%04d', $rowRankK, $rowRankK + 1))) return $this->calculate();
        // 🔴 قاعدة التارك (§١٠): مَن له تاريخ ترك لا يُحفَظ له راتب في سنة دراسية تبدأ
        // **بعد** تاريخ تركه — من أي مسار كان (فتح سنة/إعادة حساب/زرّ احتساب/شفاء ذاتي).
        // يبقى راتبه يُحسب لكل أشهر سنة تركه حتى 30-9 (رتبة السنة نفسها مسموحة).
        // زرّ «نسخ الملف لسنة» للتارك الراجع يمسح تواريخ التّرك قبل الحساب فلا يتأثّر.
        // نفس مبدأ pruneSalariesAfterDeparture و yearEmploymentFilter.
        // 🚪 (2026-09-18) «الترك من الكل» وحده يوقف الراتب — ترك الضمان/المالية/الصندوق يوقف جهته فقط (computeFrom).
        $ld = leftDateOf($this->employee);
        if ($ld !== null) {
            $depRank = ((int)substr($ld, 5, 2) >= 10) ? (int)substr($ld, 0, 4) : (int)substr($ld, 0, 4) - 1;
            $rowRank = ($this->month >= 10) ? $this->year : $this->year - 1;
            if ($rowRank > $depRank) return $this->calculate(); // بلا أي حفظ — سنة بعد الترك
            // ⚖️ 27/11/2026 (المدير: «أستاذ عندو راتب، إذا ترك من تاريخ الترك ببطّل في راتب»): شهر يبدأ بعد تاريخ الترك لا يُحفَظ له راتب أبداً، ولو بسنة تركه نفسها.
            if (sprintf('%04d-%02d-01', (int)$this->year, (int)$this->month) > $ld) return $this->calculate();
        }
        // 🔒 قفل السنة (2026-09-12): سنة مقفولة لمدرسة الموظف = الحسابات ما بتتغيّر من أي مسار (احتساب/فتح/شفاء/مكافآت) — بلا حفظ
        if (isSchoolYearLocked((int)($this->employee['school_id'] ?? 0), schoolYearOfMonth((int)$this->year, (int)$this->month))) return $this->calculate();
        // 📆 الفترة المدفوعة (2026-09-30 مايكل متى «حطّيت 9 أشهر والبطاقة طلعت 12»): شهر خارج «من شهر ← إلى شهر» بملفه لا يُحفَظ له
        // راتب من أي مسار (احتساب شهري/جماعي/مدى/شفاء)، وصفّه غير المدفوع العالق يُشال. «بنفس السنة يتغيّر»: سنة البرنامج وما بعدها
        // فقط — أشهر سنة سابقة (كانت فترته فيها غير فترة ملفه اليوم) تبقى تُحسب وتُحفَظ كما كانت.
        $syRow = schoolYearOfMonth((int)$this->year, (int)$this->month);
        if (strcmp($syRow, (string)currentSchoolYear()) >= 0 && !monthInPaidPeriod($this->employee, (int)$this->month)) {
            prunePaidPeriodRows((int)$this->employee['id'], $syRow);
            return $this->calculate(); // بلا أي حفظ
        }
        $data = $this->calculate();
        
        ensurePrimeUsdLawColumn();
        $sql = "INSERT INTO monthly_salaries (
            employee_id, school_id, month, year, school_year, grade_at_month,
            base_salary_lbp, echelon_value_lbp, base_plus_echelon_lbp,
            extra_lbp, prime_fixe_lbp, prime_fixe_usd_law, aide_complementaire_lbp, transport_complement_lbp,
            echelon_to_caisse_lbp, caisse_amount_lbp, eoc_grade_lbp, cnss_amount_lbp,
            taxable_base_lbp, income_tax_lbp, total_retenues_lbp,
            net_salary_lbp, family_allowance_lbp, transport_lbp, total_due_lbp,
            exchange_rate, net_salary_usd, total_due_usd,
            school_cnss_8_lbp, school_eoc_6_lbp, school_family_comp_6_lbp, school_end_of_service_8_5_lbp,
            is_calculated, calculated_at
        ) VALUES (
            :employee_id, :school_id, :month, :year, :school_year, :grade_at_month,
            :base_salary_lbp, :echelon_value_lbp, :base_plus_echelon_lbp,
            :extra_lbp, :prime_fixe_lbp, :prime_fixe_usd_law, :aide_complementaire_lbp, :transport_complement_lbp,
            :echelon_to_caisse_lbp, :caisse_amount_lbp, :eoc_grade_lbp, :cnss_amount_lbp,
            :taxable_base_lbp, :income_tax_lbp, :total_retenues_lbp,
            :net_salary_lbp, :family_allowance_lbp, :transport_lbp, :total_due_lbp,
            :exchange_rate, :net_salary_usd, :total_due_usd,
            :school_cnss_8_lbp, :school_eoc_6_lbp, :school_family_comp_6_lbp, :school_end_of_service_8_5_lbp,
            :is_calculated, :calculated_at
        ) ON DUPLICATE KEY UPDATE
            grade_at_month = VALUES(grade_at_month),
            base_salary_lbp = VALUES(base_salary_lbp),
            echelon_value_lbp = VALUES(echelon_value_lbp),
            base_plus_echelon_lbp = VALUES(base_plus_echelon_lbp),
            extra_lbp = VALUES(extra_lbp),
            prime_fixe_lbp = VALUES(prime_fixe_lbp),
            prime_fixe_usd_law = VALUES(prime_fixe_usd_law),
            aide_complementaire_lbp = VALUES(aide_complementaire_lbp),
            transport_complement_lbp = VALUES(transport_complement_lbp),
            echelon_to_caisse_lbp = VALUES(echelon_to_caisse_lbp),
            caisse_amount_lbp = VALUES(caisse_amount_lbp),
            eoc_grade_lbp = VALUES(eoc_grade_lbp),
            cnss_amount_lbp = VALUES(cnss_amount_lbp),
            taxable_base_lbp = VALUES(taxable_base_lbp),
            income_tax_lbp = VALUES(income_tax_lbp),
            total_retenues_lbp = VALUES(total_retenues_lbp),
            net_salary_lbp = VALUES(net_salary_lbp),
            family_allowance_lbp = VALUES(family_allowance_lbp),
            transport_lbp = VALUES(transport_lbp),
            total_due_lbp = VALUES(total_due_lbp),
            exchange_rate = VALUES(exchange_rate),
            net_salary_usd = VALUES(net_salary_usd),
            total_due_usd = VALUES(total_due_usd),
            school_cnss_8_lbp = VALUES(school_cnss_8_lbp),
            school_eoc_6_lbp = VALUES(school_eoc_6_lbp),
            school_family_comp_6_lbp = VALUES(school_family_comp_6_lbp),
            school_end_of_service_8_5_lbp = VALUES(school_end_of_service_8_5_lbp),
            is_calculated = VALUES(is_calculated),
            calculated_at = VALUES(calculated_at)";
        
        $stmt = getDB()->prepare($sql);
        $stmt->execute($data);
        // ⚖️ v2026: إذا كان هالشهر ضمن تقرير «انبعت للدولة» ⇒ علّمه «تغيّر منذ الإرسال» (يظهر بالتقرير: صحّحه / خلّيه)
        if (function_exists('legalTouch')) legalTouch((int)($this->employee['school_id'] ?? 0), (int)$this->year, (int)$this->month, trim(($this->employee['first_name_fr'] ?? '') . ' ' . ($this->employee['last_name_fr'] ?? '')), 'إعادة احتساب الراتب');
        return $data;
    }
}

/**
 * إعادة حساب رواتب سنة دراسية لأستاذ تلقائياً حسب القانون (بعد تغيير درجة/أجر إضافي/إعداد).
 * يضمن أن الراتب المعروض دائماً مطابق للقانون والمعطيات، فلا تبقى أرقام قديمة عالقة.
 * **أمان:** لا يُعاد الحساب لمن لا أساس له في الإعداد (متعاقد/موظف بمبلغ صفر = راتبه
 * مخزَّن منقول من القديم) لئلا يُصفَّر. الأستاذ الملاك يُعاد دائماً (أساسه = السلسلة).
 * $schoolYear = null ⇒ السنة الدراسية الحالية.
 */
/**
 * 🔑 المصدر الواحد لسؤال «هل يجوز للمحرّك الكامل أن يحسب هذا الموظف؟» (تستعمله كل الصفحات:
 * إعادة الحساب عند الحفظ، البطاقة السنوية، الكشف الشهري، فتح السنة، تقرير المخالفات).
 *  - الملاك، أو من له أساس بالدولار/عقد بالليرة بالإعداد → نعم دائماً.
 *  - بلا إعداد **وعنده صفوف مخزّنة بأساس > 0** (منقول من برنامجه القديم بالمليم) → لا:
 *    المحرّك يُصفِّر أساسه — تُركَّب علاواته فقط على أشهره المخزّنة (overlayStoredYearBonuses).
 *  - بلا إعداد **وبلا أي صف مخزّن بأساس** (أستاذ جديد أُدخل بملفه علاوة/نقل فقط — حالة ريتا
 *    بو عاصي بمكسيموس 2026-09-09 «ما عم ببين رواتب بالبطاقة») → نعم: يُحسب من ملفه
 *    (أساس 0 + الأجر الإضافي + النقل + محسوماتها) — لا شيء يُصفَّر لأن لا شيء منقولاً.
 */
function salaryEngineAllowed(array $emp, ?PDO $db = null): bool {
    if (($emp['employee_type'] ?? '') === 'enseignant_titulaire') return true;
    if ((float)($emp['base_salary_usd'] ?? 0) > 0 || (float)($emp['contract_salary_lbp'] ?? 0) > 0) return true;
    if (isLaborLawSalary($emp)) return true; // ⚖️ موظف على قانون العمل = له إعداد (2026-09-18)
    $id = (int)($emp['id'] ?? 0);
    if ($id <= 0) return false;
    $db = $db ?: getDB();
    // 🔴 (2026-09-23 أحمد بصبوص) «منقول» = له أشهر من البرنامج القديم فقط. من دخل بسنة البرنامج الحالية لا أشهر منقولة له،
    //    ومن صفّر المستخدم أساسه بيده من ملفه (base_cleared_by_user) قرّر «بلا أساس» ⇒ المحرّك سيّده بأساس 0 + علاواته.
    ensureBaseClearedColumn();
    if (!array_key_exists('hire_date', $emp) || !array_key_exists('base_cleared_by_user', $emp)) {
        try { $x = $db->query("SELECT hire_date, base_cleared_by_user FROM employees WHERE id = $id")->fetch(PDO::FETCH_ASSOC); if ($x) $emp = array_merge($emp, $x); } catch (Throwable $t) {}
    }
    if ((int)($emp['base_cleared_by_user'] ?? 0) === 1) return true;
    if (preg_match('/^(\d{4})-\d{4}$/', currentSchoolYear(), $cm) && (string)($emp['hire_date'] ?? '') >= $cm[1] . '-10-01') return true;
    $q = $db->prepare("SELECT 1 FROM monthly_salaries WHERE employee_id = ? AND base_plus_echelon_lbp > 0 LIMIT 1");
    $q->execute([$id]);
    return $q->fetchColumn() === false; // لا أساس منقول → المحرّك سيّده
}

/** هل لهذا الموظف بلا إعداد أساس ما يُدفَع بهذه السنة (بند علاوة فعّال أو نقل يومي بملفه)؟ — يمنع توليد أشهر كلّها أصفار */
function salaryYearPayable(int $employeeId, string $schoolYear, ?PDO $db = null): bool {
    $db = $db ?: getDB();
    $q = $db->prepare("SELECT (SELECT COUNT(*) FROM employee_bonuses WHERE employee_id = ? AND is_active = 1 AND amount > 0
                          AND (school_year IS NULL OR school_year = ?))
                        + (SELECT COUNT(*) FROM employees WHERE id = ? AND COALESCE(transport_daily_amount, 0) > 0)");
    $q->execute([$employeeId, $schoolYear, $employeeId]);
    return (int)$q->fetchColumn() > 0;
}

/**
 * 🔒 (2026-09-23 — ايف عيد #1815 عبرا: حفظ ملفه أعاد حساب 9 أشهر **مدفوعة** من 2025-2026 فصار صافيه 970,000 بدل 69,060,000)
 * الأشهر المدفوعة (is_paid=1) لسنة دراسية **سابقة** لسنة البرنامج لا تُعاد بأي إعادة حساب ضمنية (حفظ ملف، درجات، شفاءات…).
 * تُعاد فقط بفعل صريح من المستخدم: صفحات «احسب السنة» (البطاقة/الكشف الشهري)، تقرير المخالفات (زرّ التصحيح)، الإكسل، العلاوات الجماعية،
 * الإعدادات — تلك الصفحات ترفع العلم $GLOBALS['msa_recalc_paid_ok']. ما تخطّاه المحرّك يُسجَّل بالتدقيق (recalc_skipped_paid).
 */
function recalcPaidAllowed(): bool { return !empty($GLOBALS['msa_recalc_paid_ok']); }
function protectPaidMonths(string $schoolYear): bool {
    if (recalcPaidAllowed()) return false;
    if (!preg_match('/^\d{4}-\d{4}$/', $schoolYear)) return false;
    return strcmp($schoolYear, currentSchoolYear()) < 0;
}
function recalcEmployeeYear($employeeId, $schoolYear = null) {
    $db = getDB();
    ensureSalaryLaborLawColumn();
    $e = $db->prepare("SELECT id, employee_type, base_salary_usd, contract_salary_lbp, salary_labor_law, payment_months_per_year, pay_from_month, pay_to_month, hire_date, is_deleted FROM employees WHERE id = ?");
    $e->execute([$employeeId]);
    $e = $e->fetch();
    if (!$e || (int)$e['is_deleted'] === 1) return 0;

    // أمان: لا حساب كامل لمن أساسه صفر بالإعداد **وله أساس مخزَّن منقول** لئلا يُصفَّر.
    // لكنه لا يُهمَل: علاواته المسجّلة (أجر إضافي/مكافأة/نقل) تُركَّب على أشهره المخزّنة (أدناه).
    // الجديد بلا أي أساس مخزّن (ريتا بو عاصي 2026-09-09) يُحسب من ملفه (salaryEngineAllowed).
    $hasConfig = salaryEngineAllowed($e, $db);
    $hasBaseCfg = ($e['employee_type'] === 'enseignant_titulaire')
              || (float)$e['base_salary_usd'] > 0
              || (float)$e['contract_salary_lbp'] > 0
              || isLaborLawSalary($e);

    // 🔴 (2026-08-06 — حالة مارسيلا داود «الإضافي بالملف صح وبالكشف مش هوي») النداء بلا سنة
    // صريحة كان يعيد حساب السنة **التقويمية** فقط، بينما العلاوات تُحفَظ على السنة **المعروضة**
    // (writeSchoolYear) — فإذا عدّل المستخدم علاوة وهو على السنة الجديدة المفتوحة بقيت أشهرها
    // المخزّنة على القديم واختلف الكشف عن الملف. الصحيح: بلا سنة صريحة يُعاد حساب السنة
    // المعروضة + السنة التقويمية + كل السنين المفتوحة اللاحقة (المجهّزة مسبقاً من إعدادات
    // الملف نفسها) — فتبقى كل الكشوف مطابقة للملف مهما كانت السنة المعروضة.
    $sy = $schoolYear ?: writeSchoolYear();
    if (!$schoolYear && !empty($e['hire_date'])) {
        // الأستاذ الجديد الذي تاريخ دخوله في سنة دراسية **لاحقة** (عُيِّن لسنة مفتوحة)
        // يُحسب على سنة دخوله — فلا يظهر في السنة الجارية أو ما قبلها.
        $hireSy = schoolYearOfDate($e['hire_date']);
        if ($hireSy && $hireSy > $sy) $sy = $hireSy; // مقارنة نصّية صحيحة لصيغة YYYY-YYYY
    }
    if ($sy === 'all' || !preg_match('/^(\d{4})-(\d{4})$/', (string)$sy, $mm)) return 0;
    // 🎓 المرسَّم من متعاقد: سنواته قبل سنة ترسيمه لا تُحسب (الصمام نفسه بـcalculateAndSave — هنا اختصار)
    try { $cfsR = (string)$db->query("SELECT cadre_from_sy FROM employees WHERE id = " . (int)$employeeId)->fetchColumn(); } catch (Throwable $ex) { $cfsR = ''; }
    if (preg_match('/^(\d{4})-\d{4}$/', $cfsR, $cfm) && (int)$mm[1] < (int)$cfm[1]) return 0;
    try { $ekR = $db->query("SELECT employee_type, contract_from_sy FROM employees WHERE id = " . (int)$employeeId)->fetch(PDO::FETCH_ASSOC) ?: []; } catch (Throwable $ex) { $ekR = []; }
    if ($ekR && empYearBeforeContract($ekR, (string)$sy)) return 0;   // 🔁 سنة كان فيها ملاكاً قبل أن يصير متعاقداً

    // 📅 (2026-09-23 قراره «بس تغيّر شغلة لازم تتغيّر بس بالسنة اللي بتغيّر فيها») النداء بلا سنة = السنة المعروضة فقط
    //    (كان منذ 2026-08-06 يعيد أيضاً السنة التقويمية وكل السنين المفتوحة اللاحقة). البنود تُحفَظ على السنة المعروضة (writeSchoolYear)
    //    فالحساب عليها وحدها يكفي؛ السنين الأخرى لا تُمسّ إلا بفعل صريح أو بحسابها وهي معروضة.

    // المنقول بصفوف مخزّنة (متعاقد/موظف بأساس صفر): بدل تجاهُله كلياً — ركِّب علاواته
    // المسجّلة على أشهره المخزّنة، فيظهر الأجر الإضافي الذي يدخله المستخدم في ملفه
    // على البطاقة السنوية وكل الكشوف (حالة ديانا شرو 2026-08-04).
    if (!$hasConfig) return overlayStoredYearBonuses($employeeId, $sy);
    // 📆🧹 (2026-09-30 مايكل متى) الفترة المدفوعة قُصِّرت بملفه ⇒ أشهر السنة غير المدفوعة التي صارت خارجها تُشال (كانت تبقى براتب كامل بالبطاقة والكشوف)
    prunePaidPeriodRows((int)$employeeId, (string)$sy);
    // بلا أساس بالإعداد (يُحسب من علاواته فقط): إن لم يكن له ما يُدفَع هذه السنة فلا تولّد أشهراً كلّها أصفار
    if (!$hasBaseCfg && !salaryYearPayable((int)$employeeId, $sy, $db)) {
        $hasRows = $db->prepare("SELECT 1 FROM monthly_salaries WHERE employee_id = ? AND school_year = ? LIMIT 1");
        $hasRows->execute([$employeeId, $sy]);
        if ($hasRows->fetchColumn() === false) return 0; // لا شيء يُدفَع ولا صفوف → لا تولّد أصفاراً
        // صفوفه موجودة (حُسبت من علاوات أُطفئت لاحقاً) → يُعاد حسابها فتصير أصفاراً بدل بقاء الإضافي عالقاً
    }

    $y1 = (int)$mm[1]; $y2 = (int)$mm[2];
    $months = paidMonthsFor($e, $y1, $y2); // 📆 (2026-09-28) الفترة المدفوعة من ملفه (من شهر ← إلى شهر)
    $n = 0;
    $protect = protectPaidMonths($sy); $skipped = [];
    $paidSt = $protect ? $db->prepare("SELECT 1 FROM monthly_salaries WHERE employee_id = ? AND month = ? AND year = ? AND COALESCE(is_paid,0) = 1 LIMIT 1") : null;
    foreach ($months as [$m, $y]) {
        if ($protect) { $paidSt->execute([$employeeId, $m, $y]); if ($paidSt->fetchColumn()) { $skipped[] = "$y-$m"; continue; } } // 🔒 شهر مدفوع بسنة سابقة
        try { (new PayrollCalculator($employeeId, $m, $y))->calculateAndSave(); $n++; } catch (Exception $ex) {}
    }
    if ($skipped) {
        try { logAudit('recalc_skipped_paid', 'monthly_salaries', (int)$employeeId, null, ['sy' => $sy, 'skipped' => $skipped]); } catch (Throwable $ex) {}
        // 🔔 (2026-10-11 مارسيلا داود «حطّيت 54,000,000 وبقي بالتقارير 54,060,000 — هودي أرزاق الناس») ما تخطّاه المحرّك يُعلَن
        //    للصفحة الحافظة (ملف الموظف) فتُظهر تنبيهاً وكبسة تطبيق صريح بدل أن يختلف الملف عن الكشوف بصمت.
        $GLOBALS['msa_recalc_skipped'][(int)$employeeId][$sy] = array_values(array_unique(array_merge($GLOBALS['msa_recalc_skipped'][(int)$employeeId][$sy] ?? [], $skipped)));
    }
    return $n;
}

/**
 * 🔔 معاينة الأشهر المدفوعة المحمية لسنة سابقة: ما المخزّن وما الذي سيصير لو طُبِّق ملفه عليها (بلا أي حفظ).
 * يُرجع صفوفاً [month, year, old => [prime, aide, transport, net], new => [...], changed]. للتأكيد قبل التطبيق الصريح.
 */
function paidMonthsDryRun(int $employeeId, string $schoolYear): array {
    $db = getDB();
    if (!preg_match('/^\d{4}-\d{4}$/', $schoolYear)) return [];
    $st = $db->prepare("SELECT * FROM monthly_salaries WHERE employee_id = ? AND school_year = ? AND COALESCE(is_paid,0) = 1 AND COALESCE(is_indemnity_month,0) = 0 ORDER BY year, month");
    $st->execute([$employeeId, $schoolYear]);
    $out = [];
    foreach ($st->fetchAll(PDO::FETCH_ASSOC) as $r) {
        $row = ['month' => (int)$r['month'], 'year' => (int)$r['year'], 'id' => (int)$r['id'],
                'old' => ['prime' => (int)$r['prime_fixe_lbp'], 'aide' => (int)$r['aide_complementaire_lbp'], 'transport' => (int)$r['transport_lbp'], 'net' => (int)$r['net_salary_lbp']],
                'new' => null, 'changed' => false, 'error' => ''];
        try {
            $calc = new PayrollCalculator($employeeId, (int)$r['month'], (int)$r['year']);
            [$pf, $ac, $tc] = $calc->bonusComponents((float)$r['base_plus_echelon_lbp']);
            $res = $calc->computeFrom((float)$r['base_salary_lbp'], (float)$r['echelon_value_lbp'], $r['grade_at_month'], (float)$pf, (float)$ac, (float)$tc);
            $row['new'] = ['prime' => (int)$res['prime_fixe_lbp'], 'aide' => (int)$res['aide_complementaire_lbp'], 'transport' => (int)($res['transport_lbp'] ?? $tc), 'net' => (int)$res['net_salary_lbp']];
            $row['changed'] = $row['new']['prime'] !== $row['old']['prime'] || $row['new']['aide'] !== $row['old']['aide'] || $row['new']['transport'] !== $row['old']['transport'] || $row['new']['net'] !== $row['old']['net'];
        } catch (Throwable $ex) { $row['error'] = $ex->getMessage(); }
        $out[] = $row;
    }
    return $out;
}

/**
 * ✅ تطبيق ملف الموظف على أشهره المدفوعة لسنة سابقة — **بفعل صريح من المستخدم** (كبسة التأكيد بملفه).
 * يرفع علم msa_recalc_paid_ok للنداء هذا فقط، يعيد حساب السنة كلّها (المدفوع يبقى مدفوعاً — calculateAndSave لا يلمس is_paid)، ويسجّل بالتدقيق.
 */
function applyPaidMonthsExplicit(int $employeeId, string $schoolYear): int {
    if (!preg_match('/^\d{4}-\d{4}$/', $schoolYear)) return 0;
    $prev = $GLOBALS['msa_recalc_paid_ok'] ?? null;
    $GLOBALS['msa_recalc_paid_ok'] = true;
    try { $n = (int)recalcEmployeeYear($employeeId, $schoolYear); }
    finally { if ($prev === null) unset($GLOBALS['msa_recalc_paid_ok']); else $GLOBALS['msa_recalc_paid_ok'] = $prev; }
    try { logAudit('recalc_paid_explicit', 'monthly_salaries', $employeeId, null, ['sy' => $schoolYear, 'months' => $n, 'by' => $_SESSION['username'] ?? '']); } catch (Throwable $ex) {}
    return $n;
}

/**
 * «تركيب العلاوات» للموظف المنقول بصفوف مخزّنة (بلا أساس بالإعداد):
 * المحرّك الكامل ممنوع عليه (يُصفِّر أساسه)، لكن علاوات ملفه (أجر إضافي/مكافأة/نقل)
 * يجب أن تنعكس على أشهره المخزّنة — وإلا بقيت البطاقة السنوية وكل الكشوف على القديم
 * مهما عدّل المستخدم (حالة ديانا شرو 2026-08-04).
 *
 * يعدّل أعمدة العلاوات فقط ويصحّح الصافي/المستحق (ومرايا الدولار) بفرق التغيير —
 * لا يلمس الأساس ولا المحسومات المخزّنة (نفس فلسفة مسار open_year للمتعاقد المنقول).
 *
 * أمان: كل عائلة تُركَّب فقط إذا كان له سجلّ من عائلتها لتلك السنة في ملفه
 * (إضافي+مكافأة عائلة، والنقل بأنواعه عائلة) — فلا يُصفَّر نقلٌ منقول قديم لا سجلّ له.
 * العملية idempotent: إعادة تشغيلها بلا تغيير بيانات لا تبدّل شيئاً.
 */
function overlayStoredYearBonuses($employeeId, $schoolYear) {
    $db = getDB();
    if (!preg_match('/^\d{4}-\d{4}$/', (string)$schoolYear)) return 0;
    // 🔒 قفل السنة: لا تركيب على أشهر سنة مقفولة لمدرسة الموظف
    $lkSid = (int)$db->query("SELECT school_id FROM employees WHERE id = " . (int)$employeeId)->fetchColumn();
    if (isSchoolYearLocked($lkSid, (string)$schoolYear)) return 0;
    // 📅 (2026-09-20 طانيوس طنّوس «شوف آب وأيلول» — p1) المنقول الذي صار «12 شهراً» بملفه بعدما انفتحت سنته بـ10 أشهر:
    //    كانت بطاقته تعرض آب/أيلول «—» لأنّ لا صفّ لهما ولا أحد يخلقه (المحرّك ممنوع عليه). تُستكمَل أشهره الناقصة **بعد آخر شهر
    //    مخزّن** نسخةً عنه (نفس منطق فتح السنة للمنقول)، غير مدفوعة، ثم يُركَّب عليها ما بملفه أدناه.
    // 📆🧹 (2026-09-30 مايكل متى «بس غيّر شي بملف الموظف لازم تلقائياً يتغيّر بكل المحلات») والعكس: الفترة قُصِّرت بملفه ⇒ أشهره
    //    غير المدفوعة التي صارت خارجها تُشال (سنة البرنامج وما بعدها؛ المدفوع والسنين السابقة لا تُمسّ) — prunePaidPeriodRows المصدر الواحد.
    prunePaidPeriodRows((int)$employeeId, (string)$schoolYear);
    fillCarriedMissingMonths((int)$employeeId, (string)$schoolYear);

    // أي عائلات علاوات مسجّلة له هذه السنة؟ (تشمل غير الفعّالة كي يُصفَّر المطفأ)
    $fam = $db->prepare("SELECT
            COALESCE(SUM(bonus_type IN ('prime_fixe','aide_complementaire')), 0) AS n_add,
            COALESCE(SUM(bonus_type IN ('transport_complement','transport_daily')), 0) AS n_tr
        FROM employee_bonuses WHERE employee_id = ? AND (school_year IS NULL OR school_year = ?)");
    $fam->execute([$employeeId, $schoolYear]);
    $f = $fam->fetch(PDO::FETCH_ASSOC) ?: ['n_add' => 0, 'n_tr' => 0];
    $doAdd = (int)$f['n_add'] > 0;
    // النقل اليومي الثابت (عمود بطاقة الموظف) يُعدّ إعداد نقل أيضاً
    $tFixed = $db->prepare("SELECT COALESCE(transport_daily_amount, 0) FROM employees WHERE id = ?");
    $tFixed->execute([$employeeId]);
    $doTr = ((int)$f['n_tr'] > 0) || ((float)$tFixed->fetchColumn() > 0);
    // 👨‍👩‍👧 (2026-09-20 طانيوس طنوس/عبرا «حطّيت تعويضاً عائلياً وما بيّن ببطاقته») التعويض العائلي للمنقول: المسار القديم كان
    //    يركّب الإضافي والنقل فقط فبقي تعويض ملفه حبراً على ورق. مبلغ بملفه = «سجلّ من عائلته» ⇒ يُركَّب على أشهره من
    //    «من شهر» فصاعداً بالمصدر الواحد familyAllowanceForMonth (ما قبلها منقول يبقى كما هو). بلا مبلغ بملفه لا نلمس
    //    مخزّنه القديم (الإيقاف يكون بـ«إلى شهر» لا بتصفير المبلغ). المتعاقد (لا يستحقّ بالقانون) يُصفَّر له أي تعويض مخزّن.
    ensureFamilyAllowanceDateColumns();
    $empRow = $db->query("SELECT * FROM employees WHERE id = " . (int)$employeeId)->fetch(PDO::FETCH_ASSOC) ?: [];
    $famZeroAll = $empRow && !familyAllowanceEligible($empRow);
    $doFam = $empRow && !$famZeroAll && familyAllowanceHasAny($empRow); // 📅💱 مبلغ بملفه أو تغيير شهري (2026-09-24)
    $famFromKey = familyAllowanceFromKeyMin($empRow); // 👫 أبكر «من شهر» بين مدّتَي الزوجة والأولاد
    if (!$doAdd && !$doTr && !$doFam && !$famZeroAll) return 0; // لا علاوات مسجّلة → لا تلمس الصفوف المنقولة أبداً

    $rows = $db->prepare("SELECT * FROM monthly_salaries
        WHERE employee_id = ? AND school_year = ? AND COALESCE(is_indemnity_month, 0) = 0");
    $rows->execute([$employeeId, $schoolYear]);
    ensurePrimeUsdLawColumn();
    $upd = $db->prepare("UPDATE monthly_salaries SET
            prime_fixe_lbp = ?, aide_complementaire_lbp = ?, transport_complement_lbp = ?, transport_lbp = ?,
            net_salary_lbp = ?, total_due_lbp = ?, net_salary_usd = ?, total_due_usd = ?, prime_fixe_usd_law = ?, family_allowance_lbp = ?
        WHERE id = ?");
    $n = 0;
    $protectOv = protectPaidMonths((string)$schoolYear);
    foreach ($rows->fetchAll(PDO::FETCH_ASSOC) as $r) {
        if ($protectOv && (int)($r['is_paid'] ?? 0) === 1) { $GLOBALS['msa_recalc_skipped'][(int)$employeeId][(string)$schoolYear][] = $r['year'] . '-' . $r['month']; continue; } // 🔒 شهر مدفوع بسنة سابقة — لا يُمسّ إلا بفعل صريح (ويُعلَن للملف)
        try { $calc = new PayrollCalculator($employeeId, (int)$r['month'], (int)$r['year']); }
        catch (Exception $ex) { continue; }
        [$primeFixe, $aideComp, $transportComp] = $calc->bonusComponents((float)$r['base_plus_echelon_lbp']);
        $newPrime = $doAdd ? (int)floor($primeFixe) : (int)$r['prime_fixe_lbp'];
        $newAide  = $doAdd ? (int)floor($aideComp)  : (int)$r['aide_complementaire_lbp'];
        $newTr    = $doTr  ? (int)floor($transportComp) : (int)$r['transport_lbp'];
        $newTrC   = $doTr  ? (int)floor($transportComp) : (int)$r['transport_complement_lbp'];
        $dAdd = ($newPrime + $newAide) - ((int)$r['prime_fixe_lbp'] + (int)$r['aide_complementaire_lbp']);
        // 🔴 النقل داخل المستحق مرّة واحدة (العمودان نفس القيمة) — الفرق من transport_lbp وحده
        $dTr = $newTr - (int)$r['transport_lbp'];
        // 👨‍👩‍👧 التعويض العائلي لهذا الشهر (المصدر الواحد) — أشهر ما قبل «من شهر» تبقى على مخزّنها المنقول
        $mKey = (int)$r['year'] * 12 + (int)$r['month'];
        $newFam = (int)$r['family_allowance_lbp'];
        if ($famZeroAll) $newFam = 0;
        elseif ($doFam && ($famFromKey === null || $mKey >= $famFromKey)) $newFam = familyAllowanceForMonth($empRow, (int)$r['month'], (int)$r['year']);
        $dFam = $newFam - (int)$r['family_allowance_lbp'];
        $newLawUsd = $doAdd ? (int)$calc->primeUsdLaw : (int)($r['prime_fixe_usd_law'] ?? 0);
        // شهر لا معنى له (صافي 0 وحسومات > 0 على أساس > 0 — بقايا تصفير الإضافي بلا إعادة المحسومات): يُعاد حسابه كاملاً ولو لم يتغيّر شيء
        $nonsense = $doAdd && (int)$r['net_salary_lbp'] === 0 && (int)$r['total_retenues_lbp'] > 0 && (int)$r['base_plus_echelon_lbp'] > 0;
        if (!$nonsense && $dAdd === 0 && $dTr === 0 && $dFam === 0 && $newTrC === (int)$r['transport_complement_lbp'] && $newLawUsd === (int)($r['prime_fixe_usd_law'] ?? 0)) continue;
        // 🔴 امتصاص الفجوة (المنقول من القديم): إذا كان الصافي المخزّن أكبر من (الأساس+الإضافات)
        // فالفرق «أجر إضافي مخفي» موجود داخل الصافي أصلاً — تسجيله بالملف يملأ العمود
        // ولا يُضاف للصافي مرّة ثانية؛ فقط ما يزيد عن الفجوة يُعتبر علاوة جديدة فعلية.
        $gap = max(0, ((int)$r['net_salary_lbp'] + (int)$r['total_retenues_lbp'])
                    - ((int)$r['base_plus_echelon_lbp'] + (int)$r['extra_lbp'] + (int)$r['prime_fixe_lbp'] + (int)$r['aide_complementaire_lbp']));
        // 🧮 (2026-09-17 «ما بدي أخطاء») تغيّر الإضافي/المكافأة بشهر أرقامه راكبة (بلا فجوة منقولة) ⇒ المحسومات تتبعه:
        //    يُعاد حساب الشهر بقلب المحرّك (computeFrom) على أساسه المخزّن — ضمان/صندوق/ضريبة/صافي/مستحق/حصص المؤسسة
        //    بالقانون وبإعدادات ملفه. الشهر ذو الفجوة (منقول من القديم بصافٍ أكبر من مكوّناته) يبقى على فرق الصافي كما كان.
        if (($dAdd !== 0 && $gap === 0 && $doAdd) || $nonsense) {
            try {
                $res = $calc->computeFrom((float)$r['base_salary_lbp'], (float)$r['echelon_value_lbp'], $r['grade_at_month'], (float)$primeFixe, (float)$aideComp, (float)$newTr);
                // 👨‍👩‍👧 المستحق بالتعويض العائلي المقرَّر أعلاه (المحرّك يعطي تعويض ملفه لكل شهر؛ أشهر ما قبل «من شهر» تبقى على مخزّنها)
                $dueRes = max(0, (int)$res['total_due_lbp'] - (int)$res['family_allowance_lbp'] + $newFam);
                $db->prepare("UPDATE monthly_salaries SET prime_fixe_lbp = ?, aide_complementaire_lbp = ?, transport_complement_lbp = ?, transport_lbp = ?,
                        caisse_amount_lbp = ?, eoc_grade_lbp = ?, cnss_amount_lbp = ?, taxable_base_lbp = ?, income_tax_lbp = ?, total_retenues_lbp = ?,
                        net_salary_lbp = ?, total_due_lbp = ?, net_salary_usd = ?, total_due_usd = ?, prime_fixe_usd_law = ?, family_allowance_lbp = ?,
                        school_cnss_8_lbp = ?, school_eoc_6_lbp = ?, school_family_comp_6_lbp = ?, school_end_of_service_8_5_lbp = ?
                    WHERE id = ?")->execute([
                        (int)$res['prime_fixe_lbp'], (int)$res['aide_complementaire_lbp'], $newTrC, $newTr,
                        (int)$res['caisse_amount_lbp'], (int)$res['eoc_grade_lbp'], (int)$res['cnss_amount_lbp'], (int)$res['taxable_base_lbp'], (int)$res['income_tax_lbp'], (int)$res['total_retenues_lbp'],
                        (int)$res['net_salary_lbp'], $dueRes,
                        ((float)$r['exchange_rate'] > 0 ? round((int)$res['net_salary_lbp'] / (float)$r['exchange_rate'], 2) : $r['net_salary_usd']),
                        ((float)$r['exchange_rate'] > 0 ? round($dueRes / (float)$r['exchange_rate'], 2) : $r['total_due_usd']),
                        $newLawUsd, $newFam,
                        (int)$res['school_cnss_8_lbp'], (int)$res['school_eoc_6_lbp'], (int)$res['school_family_comp_6_lbp'], (int)$res['school_end_of_service_8_5_lbp'],
                        $r['id']]);
                $n++;
                continue;
            } catch (Throwable $ex) { /* يسقط للمسار القديم (فرق الصافي) */ }
        }
        $dNet = ($dAdd > 0) ? max(0, $dAdd - $gap) : $dAdd;
        $newNet = max(0, (int)$r['net_salary_lbp'] + (int)$dNet); // الصافي بالليرة كما هو — بلا تنزيل للألف (قراره 2026-11-15)
        $newDue = max(0, $newNet + $newFam + $newTr); // المستحق = الصافي + العائلي (المقرَّر أعلاه) + النقل
        $rate = (float)$r['exchange_rate'];
        $upd->execute([$newPrime, $newAide, $newTrC, $newTr, $newNet, $newDue,
            $rate > 0 ? round($newNet / $rate, 2) : $r['net_salary_usd'],
            $rate > 0 ? round($newDue / $rate, 2) : $r['total_due_usd'],
            $newLawUsd, $newFam,
            $r['id']]);
        $n++;
    }
    return $n;
}

/**
 * 📅 استكمال الأشهر الناقصة لموظف منقول بلا إعداد (2026-09-20): أشهر السنة المتوقّعة (10 أو 12 حسب ملفه) التي تلي آخر شهر مخزّن
 * له بهذه السنة وليست موجودة تُخلق نسخةً عن آخر شهر (أساس/محسومات/صافي/مستحق كما هي، غير مدفوعة)؛ التارك لا يُستكمل بعد تركه.
 * الأشهر السابقة أو الفجوات بين أشهر موجودة لا تُمسّ (قد تكون مقصودة). يُرجع عدد الأشهر المخلوقة.
 */
function fillCarriedMissingMonths(int $employeeId, string $schoolYear): int {
    $db = getDB();
    if (!preg_match('/^(\d{4})-(\d{4})$/', $schoolYear, $mm)) return 0;
    $e = $db->query("SELECT * FROM employees WHERE id = $employeeId AND is_deleted = 0")->fetch(PDO::FETCH_ASSOC);
    if (!$e) return 0;
    $y1 = (int)$mm[1]; $y2 = (int)$mm[2];
    $months = paidMonthsFor($e, $y1, $y2); // 📆 (2026-09-28) الفترة المدفوعة من ملفه (من شهر ← إلى شهر)
    $rows = $db->prepare("SELECT * FROM monthly_salaries WHERE employee_id = ? AND school_year = ? AND COALESCE(is_indemnity_month,0) = 0 ORDER BY year, month");
    $rows->execute([$employeeId, $schoolYear]);
    $have = []; $last = null;
    foreach ($rows->fetchAll(PDO::FETCH_ASSOC) as $r) { $have[(int)$r['year'] * 12 + (int)$r['month']] = true; $last = $r; }
    if (!$last) return 0; // لا شهر مخزّناً → لا مصدر للنسخ (فتح السنة/الإكسل)
    $lastKey = (int)$last['year'] * 12 + (int)$last['month'];
    $ld = leftDateOf($e);
    $n = 0;
    foreach ($months as [$m, $y]) {
        $k = $y * 12 + $m;
        if ($k <= $lastKey || isset($have[$k])) continue;
        if ($ld !== null && sprintf('%04d-%02d-01', $y, $m) > $ld) continue; // بعد تركه
        $src = $last;
        unset($src['id'], $src['created_at'], $src['updated_at']);
        $src['month'] = $m; $src['year'] = $y; $src['school_year'] = $schoolYear;
        $src['is_paid'] = 0; $src['paid_date'] = null; $src['is_calculated'] = 1; $src['calculated_at'] = date('Y-m-d H:i:s');
        $cols = array_keys($src);
        $sql = "INSERT INTO monthly_salaries (`" . implode('`,`', $cols) . "`) VALUES (" . implode(',', array_fill(0, count($cols), '?')) . ")";
        try { $db->prepare($sql)->execute(array_values($src)); $n++; } catch (Throwable $ex) {}
    }
    if ($n) { try { logAudit('fill_carried_months', 'monthly_salaries', $employeeId, null, ['sy' => $schoolYear, 'created' => $n, 'from' => $last['year'] . '-' . $last['month']]); } catch (Throwable $ex) {} }
    return $n;
}

/**
 * إعادة حساب الرواتب المخزّنة ضمن مدى تاريخي [$fromDate .. $toDate أو حتى الآن].
 * تُستدعى بعد أي تعديل على قانون (شطور ضريبة، نِسَب، حدود ضمان، سلسلة) فتتحدّث الأرقام تلقائياً.
 *
 * أمان حاسم: تتخطّى الموظفين «المنقولين بلا إعداد» (غير الملاك وأساسهم بالدولار/بالعقد = صفر)
 * تماماً كما يفعل recalcEmployeeYear، لئلا تُصفَّر رواتبهم المنقولة من البرنامج القديم.
 */
/** 🔒 (2026-11-10) هل صفّ الراتب محميّ من إعادة حساب المدى؟ = مدفوع وسنته الدراسية سابقة (protectPaidMonths) — دالّة نقيّة للفحص؛ $cache لكل سنة */
function recalcRangeRowProtected(array $r, array &$cache = []): bool {
    if ((int)($r['is_paid'] ?? 0) !== 1) return false;
    $sy = (string)($r['school_year'] ?? '');
    if (!preg_match('/^\d{4}-\d{4}$/', $sy)) $sy = (string)schoolYearOfMonth((int)($r['year'] ?? 0), (int)($r['month'] ?? 0));
    if (!isset($cache[$sy])) $cache[$sy] = protectPaidMonths($sy);
    return (bool)$cache[$sy];
}
/**
 * 📈🛡️ (12/12/2026 «اهم شي ما تخرب رواتب الموظفين اللي رتبناها وخلصنا») تغيير بالسلسلة (إنشاء/تعديل شبكة/تواريخ/حذف): يُعاد حساب **فقط** الشهر
 * الذي يتغيّر حسابه بسبب هذا التغيير — لا كل رواتب المدى كما كان (recalcSalariesInRange كان يعيد 3,600 شهراً ويغيّر أرقاماً لا علاقة لها بالسلسلة).
 * الطريقة: حسبة المحرّك (بلا حفظ) لكل شهر ملاك قبل التغيير، ثمّ $mutate()، ثمّ الحسبة بعده؛ اختلفتا ⇒ calculateAndSave، تطابقتا ⇒ الشهر لا يُمسّ.
 * السلسلة لا يقرأها المحرّك إلا للأستاذ الملاك (calculateBaseAndEchelon + حسم الدرجة) ⇒ الملاك فقط. الأشهر المدفوعة المحمية كما بـrecalcSalariesInRange.
 */
function recalcScaleChange(PDO $db, ?string $fromDate, ?string $toDate, callable $mutate): int {
    @set_time_limit(0); @ignore_user_abort(true);
    if (!$fromDate) { $mutate(); return 0; }
    $fromKey = (int)date('Y', strtotime($fromDate)) * 12 + ((int)date('n', strtotime($fromDate)) - 1);
    $toKey = $toDate ? ((int)date('Y', strtotime($toDate)) * 12 + ((int)date('n', strtotime($toDate)) - 1)) : PHP_INT_MAX;
    $rows = $db->query("SELECT ms.employee_id, ms.year, ms.month, ms.school_year, COALESCE(ms.is_paid, 0) is_paid
        FROM monthly_salaries ms JOIN employees e ON e.id = ms.employee_id
        WHERE e.is_deleted = 0 AND e.employee_type = 'enseignant_titulaire' AND COALESCE(ms.is_indemnity_month, 0) = 0 AND (ms.year * 12 + ms.month - 1) >= " . (int)$fromKey)->fetchAll(PDO::FETCH_ASSOC);
    $sig = function (array $r): ?string {
        try { $c = (new PayrollCalculator((int)$r['employee_id'], (int)$r['month'], (int)$r['year']))->calculate(); unset($c['calculated_at']); return md5(json_encode($c)); }
        catch (Throwable $e) { return null; }
    };
    $todo = []; $protCache = [];
    foreach ($rows as $i => $r) {
        $key = (int)$r['year'] * 12 + ((int)$r['month'] - 1);
        if ($key > $toKey || recalcRangeRowProtected($r, $protCache)) continue;
        $todo[$i] = $sig($r);
    }
    $mutate();
    if (function_exists('msaLookupFlush')) msaLookupFlush();
    $n = 0;
    foreach ($todo as $i => $before) {
        $r = $rows[$i]; $after = $sig($r);
        if ($after === null || $after === $before) continue;
        try { (new PayrollCalculator((int)$r['employee_id'], (int)$r['month'], (int)$r['year']))->calculateAndSave(); $n++; } catch (Throwable $e) {}
    }
    return $n;
}

function recalcSalariesInRange($db, $fromDate, $toDate = null) {
    @set_time_limit(0);
    @ignore_user_abort(true);
    if (!$fromDate) return 0;
    $fromKey = (int)date('Y', strtotime($fromDate)) * 12 + ((int)date('n', strtotime($fromDate)) - 1);
    $toKey = $toDate ? ((int)date('Y', strtotime($toDate)) * 12 + ((int)date('n', strtotime($toDate)) - 1)) : PHP_INT_MAX;
    // فقط الموظفون الذين لهم إعداد فعلي (ملاك أو أساس>0) — لا تُمسّ رواتب المنقولين بلا إعداد
    $rows = $db->query("SELECT ms.employee_id, ms.year, ms.month, ms.school_year, COALESCE(ms.is_paid, 0) is_paid
        FROM monthly_salaries ms JOIN employees e ON e.id = ms.employee_id
        WHERE e.is_deleted = 0
          AND (e.employee_type = 'enseignant_titulaire'
               OR COALESCE(e.base_salary_usd,0) > 0
               OR COALESCE(e.contract_salary_lbp,0) > 0)")->fetchAll(PDO::FETCH_ASSOC);
    $n = 0; $skipped = 0; $protCache = [];
    foreach ($rows as $r) {
        $key = (int)$r['year'] * 12 + ((int)$r['month'] - 1);
        if ($key < $fromKey || $key > $toKey) continue;
        // 🔒 (2026-11-10) شهر مدفوع بسنة دراسية سابقة لا يُعاد حسابه من هذا المسار (سعر صرف/شطور/سلسلة/إعدادات) — كان يعيد 54 ألف شهر مدفوع منذ 2017
        //    بملف الموظف الحالي (طانيوس: عقد 2025 يصير عقد اليوم). نفس حارس recalcEmployeeYear؛ التطبيق الصريح (msa_recalc_paid_ok) يفتحه.
        if (recalcRangeRowProtected($r, $protCache)) { $skipped++; continue; }
        try { (new PayrollCalculator((int)$r['employee_id'], (int)$r['month'], (int)$r['year']))->calculateAndSave(); $n++; }
        catch (Throwable $e) {}
    }
    if ($skipped) { try { logAudit('recalc_skipped_paid_range', 'monthly_salaries', 0, null, ['from' => $fromDate, 'to' => $toDate, 'skipped' => $skipped, 'recalculated' => $n]); } catch (Throwable $e) {} }
    // يُكمَّل دائماً بإعادة احتساب حصص المؤسسة للموظفين المستوردين (الذين تتخطّاهم
    // الحلقة أعلاه لأن راتبهم مُدخَل مباشرة على جدول الرواتب بلا إعداد على البطاقة).
    backfillEmployerCharges($db, $fromDate, $toDate);
    return $n;
}

/**
 * إعادة احتساب «حصص المؤسسة» (الضمان ٨٪ + التعويضات العائلية ٦٪ + نهاية الخدمة ٨.٥٪)
 * لكل صفوف الرواتب المخزّنة، اشتقاقاً من خصم الأجير ٣٪ المخزّن — **بلا مَسّ الراتب**.
 *
 * لماذا: بيانات الموظفين الحقيقية أُدخلت مباشرة على جدول الرواتب (راتب + خصم ٣٪ فقط)،
 * وحصص المؤسسة بقيت صفراً. ولا يمكن تشغيل المحرّك الكامل عليهم لأن بطاقتهم بلا أساس راتب
 * (فيُصفَّر راتبهم). فنشتقّ الأساس الخاضع من الخصم المخزّن (= خصم٣٪ ÷ نسبة الأجير) ثم نطبّق
 * حدود كل فرع (clampCnssBase) ونِسَبه المؤرّخة — تماماً كما يفعل المحرّك. العملية idempotent:
 * تُعطي القيم نفسها للصفوف المحسوبة سلفاً (الملاك والمتعاقد)، فآمنة للتشغيل على كل البرنامج.
 *
 * يُحدِّث فقط الأعمدة: school_cnss_8_lbp, school_family_comp_6_lbp, school_end_of_service_8_5_lbp.
 * (school_eoc_6_lbp للملاك يبقى كما حسبه المحرّك — لا يُمَسّ هنا.)
 */
function backfillEmployerCharges($db, $fromDate = null, $toDate = null) {
    @set_time_limit(0);
    @ignore_user_abort(true);
    $fromKey = $fromDate ? ((int)date('Y', strtotime($fromDate)) * 12 + ((int)date('n', strtotime($fromDate)) - 1)) : 0;
    $toKey   = $toDate   ? ((int)date('Y', strtotime($toDate))   * 12 + ((int)date('n', strtotime($toDate))   - 1)) : PHP_INT_MAX;
    $rows = $db->query("SELECT e.*, ms.id, ms.month, ms.year, ms.cnss_amount_lbp
        FROM monthly_salaries ms JOIN employees e ON e.id = ms.employee_id
        WHERE e.is_deleted = 0 AND ms.cnss_amount_lbp > 0"
        // (11/12/2026) نفس شرط الحلقة تحت لكن بالاستعلام: كان يحمّل كل رواتب كل السنين بالذاكرة فيقع (512م) عند إعادة احتساب مدى صغير. النتيجة نفسها.
        . ($fromDate ? ' AND (ms.year * 12 + ms.month - 1) >= ' . (int)$fromKey : '') . ($toDate ? ' AND (ms.year * 12 + ms.month - 1) <= ' . (int)$toKey : ''))->fetchAll(PDO::FETCH_ASSOC);
    $upd = $db->prepare("UPDATE monthly_salaries SET
            school_cnss_8_lbp = :c8,
            school_family_comp_6_lbp = :fam,
            school_end_of_service_8_5_lbp = :eos
        WHERE id = :id");
    $n = 0;
    foreach ($rows as $r) {
        $key = (int)$r['year'] * 12 + ((int)$r['month'] - 1);
        if ($key < $fromKey || $key > $toKey) continue;
        $m = (int)$r['month']; $y = (int)$r['year'];
        // الأساس الخاضع = خصم الأجير ٣٪ ÷ نسبة الأجير المؤرّخة (يعيد بناء الأساس بعد سقف المرض)
        $rgB = cnssRegimeOfType($r['employee_type'] ?? '');   // ⚖️ 15/12/2026: قانون صاحب السطر
        $cnssRate = getRateAsOfReg('cnss_employee_rate', $rgB, $m, $y, 3) / 100;
        $subjBase = $cnssRate > 0 ? ((float)$r['cnss_amount_lbp'] / $cnssRate) : 0;
        $isEmploye = ($r['employee_type'] === 'employe');
        $c8  = clampCnssBase($subjBase, 'maladie_maternite', $m, $y, $rgB) * (getRateAsOfReg('cnss_employer_rate', $rgB, $m, $y, 8) / 100);
        $fam = ($isEmploye && cnssBranchOn($r, 'family')) ? clampCnssBase($subjBase, 'allocations_familiales', $m, $y) * (getRateAsOf('family_compensation_rate', $m, $y, 6) / 100) : 0;
        $eos = ($isEmploye && !employeExemptEos64($r, $m, $y)) && cnssBranchOn($r, 'eos') ? clampCnssBase($subjBase, 'fin_de_service', $m, $y) * (getRateAsOf('end_of_service_rate', $m, $y, 8.5) / 100) : 0; // ⚖️ بعد 64 معفى (2026-09-26)
        $upd->execute([':c8' => floor($c8), ':fam' => floor($fam), ':eos' => floor($eos), ':id' => $r['id']]);
        $n++;
    }
    return $n;
}

/**
 * Apply biennial promotion (every 2 years on 1/10) — تطبيق التدرّج
 *
 * قاعدة القانون: التدرّج درجة عادية يأخذها الأستاذ في 1/10. الدرجات الاستثنائية
 * تُعطى عادةً في 1/1 (كانون) فيجوز اجتماع درجة عادية (تشرين) ودرجة استثنائية
 * (كانون) في نفس السنة بلا مشكلة. لكن إذا صادفت درجة استثنائية في نفس تاريخ
 * 1/10 بالضبط، لا تُجمَع الدرجتان: تؤجَّل الدرجة العادية إلى 1/10 من السنة
 * التالية (وتستمر بالتأجيل سنةً سنة إذا تكرّر التصادف).
 *
 * @param int      $effectiveYear سنة مفعول التدرّج (الافتراضي السنة الحالية)
 * @return array|false ['old_grade','new_grade','change_date','deferred']
 */
function applyBiennialPromotion($employeeId, $manual = false, $effectiveYear = null) {
    $stmt = getDB()->prepare("SELECT * FROM employees WHERE id = ? AND employee_type = 'enseignant_titulaire'");
    $stmt->execute([$employeeId]);
    $emp = $stmt->fetch();
    if (!$emp || !$emp['titularization_date']) return false;

    $newGrade = (float)$emp['current_grade'] + 1;
    if ($newGrade > 52) return false;

    $year = (int)($effectiveYear ?: date('Y'));

    // تأجيل سنةً سنة فقط إذا صادفت درجة استثنائية في نفس تاريخ 1/10 بالضبط
    // (الاجتماع مع استثنائية بتاريخ آخر من نفس السنة — مثلاً 1/1 — مسموح).
    $deferred = false;
    $guard = 0;
    $chk = getDB()->prepare(
        "SELECT COUNT(*) FROM employee_grade_history
         WHERE employee_id = ? AND law_reference IS NOT NULL AND change_date = ?"
    );
    $changeDate = sprintf('%04d-10-01', $year);
    while ($guard++ < 60) {
        $chk->execute([$employeeId, $changeDate]);
        if ((int)$chk->fetchColumn() === 0) break; // تاريخ 1/10 خالٍ من درجة استثنائية
        $year++;
        $changeDate = sprintf('%04d-10-01', $year);
        $deferred = true;
    }

    getDB()->beginTransaction();
    try {
        getDB()->prepare("UPDATE employees SET current_grade = ? WHERE id = ?")
               ->execute([$newGrade, $employeeId]);

        $note = ($manual ? 'Manual application' : 'Auto biennial promotion')
              . ($deferred ? ' — مؤجَّل: درجة استثنائية في نفس السنة' : '');
        if (function_exists('msaGhBulkDrop')) msaGhBulkDrop(); getDB()->prepare("INSERT INTO employee_grade_history (employee_id, grade_before, grade_after, change_date, reason, notes) VALUES (?, ?, ?, ?, 'biennial_promotion', ?)")
               ->execute([$employeeId, (float)$emp['current_grade'], $newGrade, $changeDate, $note]);

        getDB()->commit();
        return ['old_grade' => (float)$emp['current_grade'], 'new_grade' => $newGrade, 'change_date' => $changeDate, 'deferred' => $deferred];
    } catch (Exception $e) {
        getDB()->rollBack();
        throw $e;
    }
}

/**
 * يحسب تاريخ مفعول الدرجة الاستثنائية لأستاذ معيّن. **مصدر واحد** للحقيقة يُستعمل في
 * applyExceptionalLaw (التطبيق الفعلي) وفي عرض «تابلو الدرجات الاستثنائية» بـgrades.php
 * (حتى يتطابق التاريخ المعروض مع المطبَّق). القاعدة (قول المستخدم: «بعد التثبيت دغري
 * ببلّش الأستاذ ياخذ الدرجات الاستثنائية بكانون الثاني»):
 *  - الشهر دائماً 1/1 (كانون الثاني) — لا تشرين الأول (الأخير للتدرّج العادي فقط).
 *  - السنة = max(سنة القانون، سنة **التثبيت** + 1): فالأستاذ يبدأ بأخذ الدرجات الاستثنائية
 *    في **أوّل كانون ثاني بعد تثبيته**. مثال: جما دخلت الملاك 2023 وتثبّتت 1/10/2025 →
 *    أول استثنائية كانون 2026. (التثبيت ≠ دخول الملاك؛ التثبيت يأتي بعد فترة من الدخول.)
 *  - $referenceDate = تاريخ التثبيت (tenure_confirmation_date)، وإن كان فارغاً يُستعمل
 *    تاريخ الملاك (titularization_date) كاحتياط.
 * @param array $law صفّ من exceptional_grades_laws (يحوي effective_date).
 * @param string|null $referenceDate تاريخ التثبيت (أو الملاك احتياطاً).
 */
function exceptionalLawEffectiveDate($law, $referenceDate) {
    $lawYear = (int)date('Y', strtotime($law['effective_date']));
    $excYear = $lawYear;
    if (!empty($referenceDate)) {
        $firstJanAfterRef = (int)date('Y', strtotime($referenceDate)) + 1;
        $excYear = max($lawYear, $firstJanAfterRef);
    }
    return $excYear . '-01-01';
}

/**
 * تقسيم مقدار درجات إلى **وحدات مفردة**: كل درجة كاملة +1 لحالها، والكسر الأخير (½ عادةً) لحاله.
 * مثال: 3 → [1,1,1]؛ 4.5 → [1,1,1,1,0.5]؛ 0.5 → [0.5]؛ 6 → [1,1,1,1,1,1].
 */
function splitGradeUnits($amount) {
    $amount = round((float)$amount, 1);
    $units = [];
    $guard = 0;
    while ($amount > 0.001 && $guard++ < 120) {
        $u = ($amount >= 1) ? 1.0 : $amount;
        $units[] = $u;
        $amount = round($amount - $u, 1);
    }
    return $units;
}

/**
 * تاريخ **دخول الملاك** (الترسيم) = منه تبدأ درجة الدخول والتدرّج كاملاً (قاعدة المستخدم).
 * = `titularization_date` (المصحّح = دخول المدرسة + سنتين)، واحتياطاً `hire_date`+سنتين إن غاب.
 */
function employeeEntryDate($emp) {
    if (!empty($emp['titularization_date'])) return $emp['titularization_date'];
    return !empty($emp['hire_date']) ? date('Y-m-d', strtotime($emp['hire_date'] . ' +2 years')) : null;
}

/**
 * 🆕 أستاذ «نظام الأساتذة الجدد (4+4+2)» = دخل الملاك **بعد 2/4/2012** (تاريخ قانون 223).
 * المصدر الواحد لهذا الحدّ (يستعمله بناء الدرجات، وعدد درجات كل قانون، ولوائح الإعطاء):
 * هذا الأستاذ يأخذ 4+4+2 = 10 درجات **بديلاً** عن القوانين التاريخية 244/102/223 فلا تنطبق عليه.
 * (جوزف السرّوع 2026-09-10: «p1 بتقول عاطيهن وp2 مش عاطيهن» — كانت 244/102/223 تظهر «بعدها ما أُعطيت».)
 */
function isNewSystemTeacher($emp) {
    $d = employeeEntryDate($emp);
    return $d ? (strtotime($d) > strtotime('2012-04-02')) : false;
}

/**
 * ⚖️ سنة «تقديم التدرّج» (تشرين) لأستاذ نظام 4+4+2 — المصدر الواحد (قراره 2026-12-13).
 * القانون: عند أوّل 1/10 بعد انتهاء الدرجات العشر = سنة دخول الملاك + 3؛ يُطبَّق ابتداءً من 1/10/2027.
 * قبل ذلك التاريخ كان البرنامج يعطيه عند دخول الملاك + 1: ما أُعطي يبقى (دخول الملاك حتى 2025) ولا يُعاد.
 */
function legalAdvanceYear(int $mAY): int {
    return ($mAY + 1 >= 2027) ? $mAY + 3 : $mAY + 1;
}

/**
 * تاريخ **الملاك/التثبيت** = نفس تاريخ دخول الملاك (عنده الدرجة الفورية إلا الإجازة التعليمية،
 * ومنه تبدأ الاستثنائية بكانون). أولوية لتجاوز يدوي عبر `tenure_confirmation_date`.
 */
function tenureReferenceDate($emp) {
    if (!empty($emp['tenure_confirmation_date'])) return $emp['tenure_confirmation_date'];
    return employeeEntryDate($emp);
}

/**
 * يبني سجلّ درجات الأستاذ الملاك **حسب القانون تلقائياً** (لا ملموماً) — المصدر الواحد لإعادة البناء.
 * القاعدة (مطابِقة لورقة المستخدم لجمّا 100%):
 *  - درجة الدخول (`starting_grade` حسب الشهادة) سارية من **دخول المدرسة** (`hire_date`).
 *  - يبقى عليها حتى **التثبيت** (= دخول المدرسة + سنتان، أو tenure_confirmation_date يدوياً).
 *  - **تدرّج عادي +1** عند التثبيت (1/10) ثم +1 كل سنتين (1/10) حتى تاريخ اليوم (لا يتجاوز الدرجة الحالية).
 *  - **الدرجات الاستثنائية** (المتبقّي = current_grade − درجة الدخول − عدد التدرّجات) تُوزّع **درجة كل
 *    سنة بكانون الثاني** بدءاً من السنة التالية للتثبيت حتى الوصول للدرجة الحالية.
 * المجموع النهائي = `current_grade` المخزّنة (حقيقة ضبطها المستخدم) فلا يتغيّر؛ يتغيّر **توزيع** الدرجات
 * على السنين فقط، فيظهر الراتب متدرّجاً بدل أن يكون ثابتاً. يرجّع ملخّصاً للتحقّق.
 * @param string|null $todayOverride للاختبار فقط (تثبيت «اليوم»)، وإلا تاريخ النظام.
 */
function buildLegalGradeHistory($empId, $todayOverride = null, $dryRun = false, $force = false) {
    $db = getDB();
    // 🚀 (2026-10-03): الحساب التقديري (dryRun) على صفحات العرض يقرأ صفّ الموظف من التحميل الجماعي — كان استعلاماً لكل ملاك (235 بفحص القانون)
    $emp = ($dryRun && function_exists('msaLookupOn') && msaLookupOn() && function_exists('employeeRowCached')) ? employeeRowCached($db, (int)$empId) : null;
    if (!$emp) { $st = $db->prepare("SELECT * FROM employees WHERE id=?"); $st->execute([$empId]); $emp = $st->fetch(PDO::FETCH_ASSOC); }
    if (!$emp) throw new Exception("الموظف غير موجود");
    if ($emp['employee_type'] !== 'enseignant_titulaire') throw new Exception("ليس أستاذاً ملاكاً — لا تُبنى له درجات");
    // 🏆 (2026-09-12 «أي درجة بزيدها تثبت ما تتغيّر أبداً إلا إذا أنا بدي غيّر»): أستاذ لمس المستخدم درجاته لا يُعاد بناؤها آلياً
    // من أي مسار — فقط بزرّ «ابنِ حسب القانون» الصريح ($force). الحساب التقديري (dryRun) يبقى متاحاً للمقارنة.
    if (!$dryRun && !$force && function_exists('gradesUserAdjusted') && gradesUserAdjusted((int)$empId)) {
        return ['start' => (float)$emp['starting_grade'], 'entry_date' => employeeEntryDate($emp), 'ordinary' => 0.0, 'exceptional' => 0.0,
                'final_grade' => (float)$emp['current_grade'], 'events' => 0, 'by_law' => [], 'skipped' => true];
    }
    $entryDate = employeeEntryDate($emp);                      // دخول المدرسة = hire_date
    if (!$entryDate) throw new Exception("لا يوجد تاريخ دخول المدرسة (hire_date)");

    $start   = (float)$emp['starting_grade'];
    $current = (float)$emp['current_grade'];
    $tenureDate = tenureReferenceDate($emp);                   // التثبيت = دخول + سنتان (أو override)
    $tenureYear = (int)date('Y', strtotime($tenureDate));
    $todayTs = $todayOverride ? strtotime($todayOverride) : time();
    // 🏆 (2026-09-26 ريتا طنوس: إعادة بناء سجلّها بتاريخ اليوم أسقطت درجاتها الأربع المؤرّخة 1/1/2027 فصار كانون الثاني 15 بدل 19):
    //    الكتابة الفعلية (لا التقدير) بلا تاريخ صريح تمتدّ حتى نهاية السنة الدراسية الحالية (30/9) — كما يكتب الترسيم (grade_end) —
    //    فتبقى الدرجات المستحقّة خلال السنة بالسجلّ والمحرّك يحسب أشهرها؛ أمّا «الدرجة الحالية» بالملف فتبقى لغاية اليوم (أدناه).
    $realTodayStr = date('Y-m-d');
    $horizonExtended = false;
    if (!$dryRun && !$todayOverride && function_exists('currentSchoolYear') && preg_match('/^\d{4}-(\d{4})$/', (string)currentSchoolYear(), $hm)) {
        $eoy = strtotime($hm[1] . '-09-30');
        if ($eoy > $todayTs) { $todayTs = $eoy; $horizonExtended = true; }
    }

    // ===== منطق التدرّج العادي منقول حرفياً من برنامج المستخدم المرجعي «ف7» (calcEchelonFromTable) =====
    // درجة عادية فورية عند دخول الملاك لكل الشهادات إلا الإجازة التعليمية (gets_immediate_grade=0 → noT).
    $giOn = function_exists('msaLookupOn') && msaLookupOn(); $giK = 'gi|' . (string)$emp['diploma'];
    if ($giOn) $giM = &msaLookupMemo();
    if ($giOn && array_key_exists($giK, $giM)) $getsImmediate = $giM[$giK];   // 🚀 ذاكرة الطلب (GET فقط)
    else {
        $gi = $db->prepare("SELECT gets_immediate_grade FROM diploma_starting_grades WHERE diploma_code = ?");
        $gi->execute([$emp['diploma']]);
        $getsImmediate = $gi->fetchColumn();
        if ($giOn) $giM[$giK] = $getsImmediate;
    }
    $getsImmediate = ($getsImmediate === false) ? 1 : (int)$getsImmediate;
    $noT = ($getsImmediate === 0); // الإجازة التعليمية: لا درجة فورية، أوّل عادية بعد سنتين

    $mAY = (int)date('Y', strtotime($entryDate));   // سنة دخول الملاك
    // السنة الدراسية الحالية (تشرين→أيلول): شهر ≥ 10 → السنة، وإلا السنة − 1
    $tM = (int)date('n', $todayTs); $tY = (int)date('Y', $todayTs);
    $cAY = ($tM >= 10) ? $tY : ($tY - 1);
    $yrs = max(0, $cAY - $mAY);
    $entryTs = strtotime($entryDate);

    // ===== الدرجات الاستثنائية تُطبَّق تلقائياً حسب القوانين (auto_apply=1). قانون 344 يدوي دائماً ولا يُبنى آلياً. =====
    $autoLaws = [];
    if ($giOn && isset($giM['autolaws'])) $autoLawRows = $giM['autolaws'];     // 🚀 ذاكرة الطلب (GET فقط)
    else { $autoLawRows = $db->query("SELECT * FROM exceptional_grades_laws WHERE is_active=1 AND auto_apply=1")->fetchAll(); if ($giOn) $giM['autolaws'] = $autoLawRows; }
    foreach ($autoLawRows as $L) {
        $autoLaws[(string)$L['law_number']] = $L;
    }
    // جداول المنح التاريخية الثابتة (سنة كانون 1/1 → عدد الدرجات). نصف 223 = آلية تقديم التدرّج (مطبّقة في $adv).
    $histSchedule = [
        '244' => [2001 => 1, 2002 => 1, 2003 => 1],
        '102' => [2009 => 1, 2010 => 1, 2011 => 1],
        '223' => [2010 => 2, 2011 => 2],
    ];

    $isNew = isNewSystemTeacher($emp);              // أستاذ جديد (نظام 4+4+2) — المصدر الواحد
    // 🔴🔴 التدرّج العادي يجري على جدوله الطبيعي **دائماً** (لا يُعطَّل بانتظار إكمال الدرجات
    // الاستثنائية). صحّحه المستخدم بمرجع مارغريتا بونصار (مارغريتا.xlsx، 2026-06-22): إجازة تعليمية
    // ملاك 1/10/2023 أخذت درجتها العادية في تشرين 2025 (ملاك+سنتان) رغم أنّ دفعة 4+4+2 الأخيرة
    // في كانون 2026 — فالشرط القديم `$completed` (الذي كان يؤجّل العادية حتى تشرين mAY+3) كان
    // يُسقِط هذه الدرجة خطأً ويُنقِص الراتب درجةً كاملة طوال السنة. أُزيل الشرط.
    // التحقّق: مارغريتا → 26 (مطابق الإكسل رقماً برقم)؛ المراجع ثابتة (جما 11، شربل مرعي 19،
    // مارسيلا 23 [نص floor]، أندريه/القدامى بلا تغيير لأنّ شرطهم كان مستوفىً أصلاً).
    $events = [];
    // التدرّج العادي = نصف درجة (0.5) لكل سنة (كل سنتين درجة كاملة).
    // - غير الإجازة التعليمية: **درجة عادية كاملة فورية (+1)** عند دخول الملاك (دائماً).
    // - 0.5/سنة من السنة التالية للدخول (إجازة تعليمية: أوّل نصف في mAY+1 فتكتمل درجة في mAY+2).
    if (!$noT) {
        $events[] = ['date' => $mAY . '-10-01', 'type' => 'ordinary', 'delta' => 1.0]; // فورية كاملة
    }
    for ($y = $mAY + 1; $y <= $cAY; $y++) {
        $events[] = ['date' => $y . '-10-01', 'type' => 'ordinary', 'delta' => 0.5];
    }

    if (!$isNew) {
        // ----- أستاذ قديم (دخل الملاك ضمن حقبة المنح التاريخية ≤ 2/4/2012): يأخذها **بالكامل** -----
        // القاعدة (مؤكَّدة من المستخدم 2026-06-21): الدرجات الاستثنائية التاريخية (244+102+223) تُعطى
        // كاملةً لكل أستاذ ملاك من تلك الحقبة، **بغضّ النظر عن تاريخ دخوله الملاك** مقابل تواريخ المنح
        // — بشرط أن يكون قد مرّ على دخوله الملاك **3 سنوات على الأقل**. أما من دخل الملاك بعد هذه
        // الحقبة فيأخذ نسخة المستجدّ (4+4+2) في الفرع التالي (نصّ ملف القوانين: «بعد هذه التواريخ»).
        $inMalakYears = ($todayTs - $entryTs) / (365.25 * 86400);
        if ($inMalakYears >= 3) {
            foreach ($histSchedule as $ln => $sched) {
                if (!isset($autoLaws[$ln])) continue;             // معطّل/يدوي → تخطَّ
                foreach ($sched as $y => $cnt) {
                    // المنحة بتاريخها إن وقعت بعد دخول الملاك، وإلا تُقيَّد عند دخول الملاك (لا قبل التثبيت)
                    $gd = (strtotime("$y-01-01") >= $entryTs) ? "$y-01-01" : $entryDate;
                    if (strtotime($gd) <= $todayTs) {
                        $events[] = ['date' => $gd, 'type' => 'exceptional', 'delta' => $cnt, 'law' => $ln];
                    }
                }
            }
            // نصف درجة قانون 223 «تقديم التدرّج سنة» = نصف درجة استثنائية صريحة
            if (isset($autoLaws['223'])) {
                $events[] = ['date' => $entryDate, 'type' => 'exceptional', 'delta' => 0.5, 'law' => '223'];
            }
            if (isset($autoLaws['2017'])) {
                $n2017 = law2017GradesFor($emp);                  // 6 / 2 / 0 حسب الأستاذ
                if ($n2017 > 0) {
                    $d2017 = exceptionalLawEffectiveDate($autoLaws['2017'], $entryDate);
                    if (strtotime($d2017) < $entryTs) $d2017 = $entryDate;
                    if (strtotime($d2017) <= $todayTs) {
                        $events[] = ['date' => $d2017, 'type' => 'exceptional', 'delta' => $n2017, 'law' => '2017'];
                    }
                }
            }
        }
    } else {
        // ----- أستاذ داخل بعد حقبة المنح التاريخية (> 2/4/2012): نسخة المستجدّ 4 + 4 + 2 -----
        // ملف القوانين: «أما الأساتذة الذين يدخلون الملاك بعد هذه التواريخ: يحصلون على أربع درجات
        // في كانون بعد دخولهم، ثم أربع في الذي يليه، ثم درجتين، ثم يُقدَّم تدرّجهم سنة واحدة.»
        $batches = [1 => 4, 2 => 4, 3 => 2];
        foreach ($batches as $k => $amt) {
            $y = $mAY + $k;
            if (strtotime("$y-01-01") <= $todayTs) {
                $events[] = ['date' => "$y-01-01", 'type' => 'exceptional', 'delta' => $amt];
            }
        }
        // «يُقدَّم تدرّجهم سنة واحدة» = نصف درجة إضافية تظهر عند **أوّل تشرين بعد دخول الملاك (mAY+1)** — لا عند mAY+3.
        // 🔴 صحّحها كشف ملاك عبرا تشرين 2026 (2026-09-12، «لازم يطلعوا هني ذاتهن تبع السنة»): ايليو نوفل/ريتا الحايك… (ملاك 10/2024)
        //    عنده 20 بتشرين 2025 لا 19.5 و24 بكانون 2026؛ اندي يونان (ملاك 10/2025) 20 بتشرين 2026 لا 19.5؛ ماريا حليحل (إجازة
        //    جامعية، ملاك 10/2024) 16 بكانون 2026 لا 15.5 — أي أنّ نصف «تقديم التدرّج» يُضاف مع أوّل نصف عادي فيكتمل درجةً كاملةً.
        //    (كان mAY+3 فحرم دفعتَي 2023 و2024 من نصف درجة سنتين — «الـ13 درجة دفعة 2023» المعلّقة). تُضاف بعد حلول تاريخها فقط.
        // ⚖️ (قراره 2026-12-13 «ابتدا من السنة الجاية 1-10-2027 بطبق القانون والتعديلات اللي انا عملها بتبقى وبتكمل من بعدها»):
        //    القانون = الدرجة المقدَّمة تأتي عند أوّل 1/10 **بعد انتهاء العشرة** (mAY+3). ما أُعطي قبل 1/10/2027 بالقاعدة السابقة (mAY+1)
        //    يبقى كما هو ويكمل منه (لا إرجاع ولا درجة مرّتين) ⇒ القانون يسري على مَن كان تقديمه سيقع من 1/10/2027 وطالع (دخول الملاك 2026 وما بعد).
        $compYear = legalAdvanceYear($mAY);
        if (strtotime($compYear . '-10-01') <= $todayTs) {
            $events[] = ['date' => $compYear . '-10-01', 'type' => 'ordinary', 'delta' => 0.5, 'comp' => true];
        }
        // قانون 2017 يبقى مستحقّاً لمن دخل الملاك حتى 30/9/2017 (law2017GradesFor يرجع 0 لمن دخل بعدها)
        if (isset($autoLaws['2017'])) {
            $n2017 = law2017GradesFor($emp);                      // 6 / 2 / 0 حسب الشهادة وتاريخ الملاك
            if ($n2017 > 0) {
                $d2017 = exceptionalLawEffectiveDate($autoLaws['2017'], $entryDate);
                if (strtotime($d2017) < $entryTs) $d2017 = $entryDate;
                if (strtotime($d2017) <= $todayTs) {
                    $events[] = ['date' => $d2017, 'type' => 'exceptional', 'delta' => $n2017, 'law' => '2017'];
                }
            }
        }
    }

    // ----- قوانين تلقائية أخرى أضافها المستخدم (غير المعروفة و≠344): تُطبَّق إن كان دخول الملاك ضمن نافذتها -----
    foreach ($autoLaws as $ln => $L) {
        if (in_array((string)$ln, ['244','102','223','2017','344'], true)) continue;
        $to = $L['effective_to'];
        if ($to && $entryTs > strtotime($to)) continue;           // دخل بعد انتهاء القانون → غير مستحقّ
        $d = exceptionalLawEffectiveDate($L, $entryDate);
        if (strtotime($d) <= $todayTs && (float)$L['grades_count'] > 0) {
            $events[] = ['date' => $d, 'type' => 'exceptional', 'delta' => (float)$L['grades_count'], 'law' => $ln];
        }
    }

    // ----- الحفاظ على قانون 344 المطبّق يدوياً (لا يُمَسّ من البناء التلقائي) -----
    // 🚀 تحميل جماعي مرّة واحدة بالطلب (GET): صفوف 344 واليدوية لكل الموظفين بسؤال واحد بدل سؤالين **لكل موظف**
    $ghBulk = null;
    if ($giOn) {
        if (!isset($giM['gh_bulk'])) {
            $giM['gh_bulk'] = ['344' => [], 'manual' => []];
            try {
                foreach ($db->query("SELECT employee_id, change_date, grade_after, grade_before, delta, counted, notes, law_reference, reason
                                     FROM employee_grade_history WHERE law_reference='344' OR reason='manual' ORDER BY id")->fetchAll(PDO::FETCH_ASSOC) as $gr) {
                    $gid = (int)$gr['employee_id'];
                    if ((string)$gr['law_reference'] === '344') $giM['gh_bulk']['344'][$gid][] = ['change_date' => $gr['change_date'], 'd' => (float)$gr['grade_after'] - (float)$gr['grade_before']];
                    if ((string)$gr['reason'] === 'manual') $giM['gh_bulk']['manual'][$gid][] = ['change_date' => $gr['change_date'], 'd' => ($gr['delta'] !== null ? $gr['delta'] : (float)$gr['grade_after'] - (float)$gr['grade_before']), 'counted' => $gr['counted'], 'notes' => $gr['notes']];
                }
            } catch (Throwable $eGh) { $giM['gh_bulk'] = false; }
        }
        if (is_array($giM['gh_bulk'])) $ghBulk = $giM['gh_bulk'];
    }
    if ($ghBulk !== null) $man = $ghBulk['344'][(int)$empId] ?? [];
    else { $man = $db->prepare("SELECT change_date, (grade_after - grade_before) d FROM employee_grade_history WHERE employee_id=? AND law_reference='344'");
    $man->execute([$empId]); }
    foreach ($man as $m) {
        $events[] = ['date' => $m['change_date'], 'type' => 'exceptional', 'delta' => (float)$m['d'], 'law' => '344'];
    }

    // ----- الحفاظ على الدرجات اليدوية (reason='manual'، بقرار المستخدم خارج القانون) — تُعاد كما هي بعد البناء -----
    if ($ghBulk !== null) $manualRows = $ghBulk['manual'][(int)$empId] ?? [];
    else {
    $manualRows = $db->prepare("SELECT change_date, COALESCE(delta, grade_after-grade_before) d, counted, notes
                                FROM employee_grade_history WHERE employee_id=? AND reason='manual'");
    $manualRows->execute([$empId]);
    $manualRows = $manualRows->fetchAll(PDO::FETCH_ASSOC);
    }

    usort($events, fn($a,$b) => strcmp($a['date'], $b['date']));

    // 🔵 كل درجة استثنائية تُخزَّن **مفردة** (+1، والكسر الأخير +½ لحاله) — طلب المستخدم:
    //    3 درجات = 1+1+1، و4.5 = 1+1+1+1+½، كل وحدة صفّ مستقل بتاريخها وشك-ماركها.
    //    التقسيم لا يغيّر المجموع ولا التاريخ ولا الراتب — عرض/تفصيل فقط. (العادية تبقى كما هي: ≤1.)
    $unitEvents = [];
    foreach ($events as $ev) {
        if ($ev['type'] === 'exceptional' && round((float)$ev['delta'], 1) > 1) {
            foreach (splitGradeUnits($ev['delta']) as $u) { $e2 = $ev; $e2['delta'] = $u; $unitEvents[] = $e2; }
        } else {
            $unitEvents[] = $ev;
        }
    }
    $events = $unitEvents;

    // وضع «حساب فقط» (dryRun): يحسب الدرجة النهائية من القانون بلا أي كتابة على القاعدة —
    // للمقارنة بين ما يعطيه القانون وما هو مخزَّن (فحص شامل بلا تعديل بيانات).
    if ($dryRun) {
        $g = $start; $nExc = 0.0; $nOrd = 0.0; $byLaw = [];
        foreach ($events as $ev) {
            $after = min(52, round($g + $ev['delta'], 1));
            if ($after == $g) continue;
            if ($ev['type'] === 'ordinary') $nOrd += ($after - $g);
            else { $nExc += ($after - $g); $byLaw[$ev['law'] ?? '4+4+2'] = ($byLaw[$ev['law'] ?? '4+4+2'] ?? 0) + ($after - $g); }
            $g = $after;
        }
        // الدرجات اليدوية المحسوبة (دخلت أساس الراتب) تُضاف للدرجة المتوقّعة حتى تطابق المخزّنة (لا تُعتبر «انحرافاً»).
        $todayStr = date('Y-m-d', $todayTs);
        foreach ($manualRows as $mr) {
            if ((int)$mr['counted'] && $mr['change_date'] <= $todayStr) $g = min(52, round($g + (float)$mr['d'], 1));
        }
        return ['start'=>$start, 'entry_date'=>$entryDate, 'ordinary'=>$nOrd,
                'exceptional'=>$nExc, 'final_grade'=>$g, 'events'=>count($events)+1, 'by_law'=>$byLaw, 'dry'=>true];
    }

    $db->beginTransaction();
    try {
        if (function_exists('msaGhBulkDrop')) msaGhBulkDrop(); $db->prepare("DELETE FROM employee_grade_history WHERE employee_id=?")->execute([$empId]);
        // إعادة البناء تلقائياً = كل الدرجات محسوبة (counted=1)؛ المستخدم يشيل ما لا يريده لاحقاً بملف الدرجات.
        if (function_exists('msaGhBulkDrop')) msaGhBulkDrop(); $db->prepare("INSERT INTO employee_grade_history (employee_id,grade_before,grade_after,delta,counted,change_date,reason,notes) VALUES (?,0,?,?,1,?,'titularization','دخول الملاك')")
           ->execute([$empId, $start, $start, $entryDate]);
        $g = $start; $nExc = 0; $nOrd = 0;
        foreach ($events as $ev) {
            $before = $g; $after = min(52, round($g + $ev['delta'], 1));
            if ($after == $before) continue;                      // لا تَكتب صفّاً صفريّاً (وصلت السقف)
            $delta = round($after - $before, 1);
            if ($ev['type'] === 'ordinary') {
                $nOrd += ($after - $before);
                $note = !empty($ev['comp']) ? 'تقديم التدرّج (تشرين)' : 'تدرّج عادي (تشرين)';
                if (function_exists('msaGhBulkDrop')) msaGhBulkDrop(); $db->prepare("INSERT INTO employee_grade_history (employee_id,grade_before,grade_after,delta,counted,change_date,reason,notes) VALUES (?,?,?,?,1,?,'biennial_promotion',?)")
                   ->execute([$empId, $before, $after, $delta, $ev['date'], $note]);
            } else {
                $nExc += ($after - $before);
                $lawRef = !empty($ev['law']) ? $ev['law'] : null;
                $note = $lawRef ? ('قانون ' . $lawRef) : 'درجات استثنائية (4+4+2)';
                if (function_exists('msaGhBulkDrop')) msaGhBulkDrop(); $db->prepare("INSERT INTO employee_grade_history (employee_id,grade_before,grade_after,delta,counted,change_date,reason,law_reference,notes) VALUES (?,?,?,?,1,?,'exceptional',?,?)")
                   ->execute([$empId, $before, $after, $delta, $ev['date'], $lawRef, $note]);
            }
            $g = $after;
        }
        $db->prepare("UPDATE employees SET current_grade=? WHERE id=?")->execute([$g, $empId]);
        // أعِد إدراج الدرجات اليدوية المحفوظة (بقيمها وتواريخها وحالة احتسابها)، ثم أعِد الربط لتشمل الدرجة الحالية.
        if (!empty($manualRows)) {
            if (function_exists('msaGhBulkDrop')) msaGhBulkDrop(); $insM = $db->prepare("INSERT INTO employee_grade_history (employee_id,grade_before,grade_after,delta,counted,change_date,reason,law_reference,notes) VALUES (?,0,?,?,?,?,'manual',NULL,?)");
            foreach ($manualRows as $mr) {
                $insM->execute([$empId, (float)$mr['d'], (float)$mr['d'], (int)$mr['counted'], $mr['change_date'], ($mr['notes'] !== null && $mr['notes'] !== '') ? $mr['notes'] : 'درجة يدوية (بقرار المدرسة)']);
            }
            $g = rechainGradeHistory($empId);   // يعيد الحساب شاملاً اليدوية (يحترم التاريخ/الاحتساب)
        }
        if ($horizonExtended) { // الدرجة الحالية بالملف = آخر درجة مؤرّخة لغاية اليوم (المستقبلية بالسجلّ فقط)
            $gq = $db->prepare("SELECT grade_after FROM employee_grade_history WHERE employee_id = ? AND grade_after >= 1 AND change_date <= ? ORDER BY change_date DESC, id DESC LIMIT 1");
            $gq->execute([$empId, $realTodayStr]);
            $gNow = $gq->fetchColumn();
            if ($gNow === false) $gNow = $start; // دخول الملاك نفسه لاحق لليوم (مرسَّم من تشرين القادم) ⇒ درجة الدخول
            $db->prepare("UPDATE employees SET current_grade = ? WHERE id = ?")->execute([(float)$gNow, $empId]); $g = (float)$gNow;
        }
        $db->commit();
    } catch (Exception $e) { $db->rollBack(); throw $e; }

    return ['start'=>$start, 'entry_date'=>$entryDate, 'ordinary'=>$nOrd,
            'exceptional'=>$nExc, 'final_grade'=>$g, 'events'=>count($events)+1];
}

/**
 * فحص مطابقة القانون: لكل أستاذ ملاك (ضمن المدارس المختارة) يحسب الدرجة من القوانين
 * (buildLegalGradeHistory في وضع dryRun، بلا أي كتابة) ويقارنها بالدرجة المخزّنة.
 * يرجع صفّاً لكل أستاذ: {id, name_ar/fr, diploma, school_id, stored, law, gap, ok, err}.
 * $schoolIds = مصفوفة معرّفات مدارس (أو null/فارغة = كل المدارس).
 * لا يعدّل أي بيانات إطلاقاً — للعرض والمراقبة فقط.
 */
function lawConsistencyCheck($schoolIds = null, $schoolYear = null) {
    $db = getDB();
    // 🔴 «الأرقام تركب»: نفس فلتر السنة الدراسية المعتمد بكل البرنامج (yearEmploymentFilter) —
    // يُحتسب فقط أساتذة الملاك الموجودون فعلاً بالسنة المختارة، والتارك لا يظهر بعد سنة تركه
    // (كان الفحص يعدّ كل الملاك التاريخيين بمن فيهم التاركين فيطلع العدد منفوخاً).
    if ($schoolYear === null) $schoolYear = activeSchoolYear();
    [$yf, $yp] = yearEmploymentFilter($schoolYear);
    $sql = "SELECT id, first_name_ar, last_name_ar, first_name_fr, last_name_fr, diploma,
                   school_id, starting_grade, current_grade, hire_date, titularization_date
            FROM employees WHERE employee_type='enseignant_titulaire' AND is_deleted=0" . $yf;
    if (is_array($schoolIds) && !empty($schoolIds)) {
        $in = implode(',', array_map('intval', $schoolIds));
        $sql .= " AND school_id IN ($in)";
    }
    $sql .= " ORDER BY school_id, REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(first_name_ar,''),first_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), REPLACE(REPLACE(REPLACE(REPLACE(REPLACE(COALESCE(NULLIF(last_name_ar,''),last_name_fr),'أ','ا'),'إ','ا'),'آ','ا'),'ى','ي'),'ة','ه'), id";
    $st = $db->prepare($sql);
    $st->execute($yp);
    $rows = $st->fetchAll(PDO::FETCH_ASSOC);
    $out = [];
    foreach ($rows as $e) {
        $stored = (float)$e['current_grade'];
        try { $r = buildLegalGradeHistory((int)$e['id'], null, true); $law = (float)$r['final_grade']; $err = null; }
        catch (Throwable $ex) { $law = null; $err = $ex->getMessage(); }
        $ok = ($law !== null && abs($law - $stored) < 0.001);
        $out[] = [
            'id' => (int)$e['id'],
            'name_ar' => trim(($e['first_name_ar'] ?? '') . ' ' . ($e['last_name_ar'] ?? '')),
            'name_fr' => trim(($e['first_name_fr'] ?? '') . ' ' . ($e['last_name_fr'] ?? '')),
            'diploma' => $e['diploma'], 'school_id' => (int)$e['school_id'],
            'stored' => $stored, 'law' => $law,
            'gap' => ($law === null ? null : round($law - $stored, 1)),
            'ok' => $ok, 'err' => $err,
        ];
    }
    return $out;
}

/**
 * فحص مطابقة القانون لأستاذ واحد (نفس منطق lawConsistencyCheck لصفّ واحد).
 */
function lawConsistencyCheckOne($empId) {
    $res = null;
    try { $r = buildLegalGradeHistory((int)$empId, null, true); $law = (float)$r['final_grade']; $err = null; }
    catch (Throwable $ex) { $law = null; $err = $ex->getMessage(); }
    $stored = (float)getDB()->query("SELECT current_grade FROM employees WHERE id=" . (int)$empId)->fetchColumn();
    return ['stored' => $stored, 'law' => $law,
            'gap' => ($law === null ? null : round($law - $stored, 1)),
            'ok' => ($law !== null && abs($law - $stored) < 0.001), 'err' => $err];
}

/**
 * 🔵 شفاء ذاتي: تقسيم الدرجات الاستثنائية **الملمومة** (مقدارها > 1) لأستاذ واحد إلى وحدات مفردة
 * (+1، والكسر ½) — كل درجة صفّ مستقل بتاريخها وشك-ماركها. آمن تماماً: لا يغيّر المجموع ولا التواريخ
 * ولا الرواتب (يتحقّق أنّ الدرجة الحالية لم تتغيّر، وإلا يتراجع). يُستدعى عند عرض لوحة الدرجات فيُطبَّق
 * مرّة واحدة لكل أستاذ (بعدها لا يبقى صفّ ملموم فيصير لا-عمل). يرجّع true إن جرى تقسيم.
 */
function splitExceptionalUnitsForEmployee($empId) {
    $db = getDB();
    $empId = (int)$empId;
    $lumped = $db->query("SELECT * FROM employee_grade_history
        WHERE employee_id=$empId AND reason NOT IN ('titularization','biennial_promotion','manual')
          AND ROUND(ABS(COALESCE(delta, grade_after-grade_before)),1) > 1
        ORDER BY change_date, id")->fetchAll(PDO::FETCH_ASSOC);
    if (empty($lumped)) return false;
    $before = (float)$db->query("SELECT current_grade FROM employees WHERE id=$empId")->fetchColumn();
    $ownTx = !$db->inTransaction();
    if ($ownTx) $db->beginTransaction();
    try {
        if (function_exists('msaGhBulkDrop')) msaGhBulkDrop(); $ins = $db->prepare("INSERT INTO employee_grade_history (employee_id,grade_before,grade_after,delta,counted,change_date,reason,law_reference,notes) VALUES (?,?,?,?,?,?,?,?,?)");
        if (function_exists('msaGhBulkDrop')) msaGhBulkDrop(); $del = $db->prepare("DELETE FROM employee_grade_history WHERE id=?");
        foreach ($lumped as $r) {
            $eff = round((float)($r['delta'] !== null ? $r['delta'] : ($r['grade_after'] - $r['grade_before'])), 1);
            $sign = $eff < 0 ? -1 : 1;
            foreach (splitGradeUnits(abs($eff)) as $u) {
                $ins->execute([$empId, 0, $sign * $u, $sign * $u, $r['counted'], $r['change_date'], $r['reason'], $r['law_reference'], $r['notes']]);
            }
            $del->execute([(int)$r['id']]);
        }
        $after = rechainGradeHistory($empId);            // يعيد الربط + الدرجة الحالية (لغاية اليوم)
        if (abs($after - $before) > 0.001) throw new Exception("split mismatch $before/$after");
        if ($ownTx) $db->commit();
        return true;
    } catch (Throwable $e) {
        if ($ownTx && $db->inTransaction()) $db->rollBack();
        return false;                                    // فشل آمن: يبقى ملموماً بلا أي ضرر
    }
}

/**
 * إعادة ربط سلسلة درجات الأستاذ من عمود `delta` و`counted` (بلا حذف أي صف):
 * يمشي على الأحداث بالترتيب الزمني، يبدأ من 0، ويطبّق delta كل حدث **محسوب** فقط
 * (counted=1، ودخول الملاك دائماً محسوب)؛ الحدث غير المحسوب يبقى ظاهراً لكن لا يُقدّم الدرجة
 * (grade_before=grade_after) مع الحفاظ على delta الأصلي ليُعاد تفعيله عند إعادة التأشير.
 * يحدّث grade_before/grade_after لكل صف + current_grade. يرجع الدرجة النهائية.
 * **لا يلمس عمود delta إطلاقاً** (هو القيمة الثابتة لكل درجة).
 */
function rechainGradeHistory($empId) {
    $db = getDB();
    $rows = $db->query("SELECT id, reason, grade_before, grade_after, delta, counted, change_date
                        FROM employee_grade_history WHERE employee_id=" . (int)$empId . "
                        ORDER BY change_date ASC, id ASC")->fetchAll(PDO::FETCH_ASSOC);
    $ownTx = !$db->inTransaction();
    if ($ownTx) $db->beginTransaction();
    try {
        $running = 0.0;
        $today = date('Y-m-d');
        $asOfToday = 0.0;   // الدرجة الحالية = القيمة لغاية اليوم (الأسطر المستقبلية «فتح السنة» تُسلسَل لكن لا تدخل current_grade)
        if (function_exists('msaGhBulkDrop')) msaGhBulkDrop(); $upd = $db->prepare("UPDATE employee_grade_history SET grade_before=?, grade_after=? WHERE id=?");
        foreach ($rows as $r) {
            $isTitul = ($r['reason'] === 'titularization');
            $delta = ($r['delta'] === null) ? ((float)$r['grade_after'] - (float)$r['grade_before']) : (float)$r['delta'];
            $counts = $isTitul || ((int)$r['counted'] === 1);
            $before = $running;
            $after  = $counts ? round(min(52, $running + $delta), 1) : $running;
            $upd->execute([$before, $after, (int)$r['id']]);
            $running = $after;
            if ($r['change_date'] <= $today) $asOfToday = $running;   // آخر درجة سارية اليوم
        }
        $db->prepare("UPDATE employees SET current_grade=? WHERE id=?")->execute([$asOfToday, $empId]);
        if ($ownTx) $db->commit();
        return $asOfToday;
    } catch (Throwable $e) { if ($ownTx) $db->rollBack(); throw $e; }
}

/**
 * 📅 درجات الأستاذ الملاك عند **فتح سنة دراسية جديدة** — المصدر الواحد (يستعمله pages/open_year.php).
 *
 * 🔴 قاعدة المستخدم (2026-09-12): «أنا قبل بسنة بكون مرتّب الدرجات — ما تغيّر، انت بس تفتح سنة جديدة
 * كمّل التدرّج عادي؛ إذا عاطي زيادة درجة من عندي بدّي ياها تضلّ». أي:
 *   الدرجة بالسنة الجديدة = **درجته المخزّنة كما رتّبها** (بما فيها أي زيادة يدوية) + **ما يضيفه القانون لهذه السنة فقط**:
 *   (1) التدرّج العادي (0.5، أو 1.0 مع نصف «تقديم التدرّج» لنظام 4+4+2) → مؤرّخ {y1}-10-01
 *   (2) الدرجات الاستثنائية المستحقّة بالقانون (دفعات 4+4+2…) → مؤرّخة {y2}-01-01
 * مقدار كل نوع = فرق (نهاية السنة الجديدة − نهاية السنة السابقة) من `buildLegalGradeHistory` (dryRun، بلا كتابة)
 * فيُحترَم نفس منطق 4+4+2 والقوانين والإجازة التعليمية. **لا يُعاد بناء الدرجات من الصفر ولا تُقارَن بالقانون**:
 * كان هنا «أمان» يعطي مَن درجته ≠ القانون نصف درجة فقط بلا استثنائي — فحرم 23 أستاذاً (دفعة 2023-2024 أعطاهم
 * درجة كاملة بدل نصف) من درجتَي كانون 2027 — أُزيل بطلبه.
 *  - الأساس = درجة نهاية السنة السابقة من السجلّ (تشمل سنين فُتحت سابقاً) — لا يلمس current_grade ولا السنين السابقة. السقف 52.
 *  - idempotent وذاتي التصحيح: صفوف «(فتح السنة)» الموجودة بنفس التاريخين إن طابقت المستحقّ لا تُعاد؛ وإن خالفته
 *    (فُتحت بالقاعدة القديمة) وكانت بنصّها الآلي (لم يلمسها المستخدم) تُستبدَل؛ وإن عدّلها المستخدم تُترَك كما هي.
 * يُرجع عدد الأحداث المضافة/المصحَّحة (0/1/2).
 */
function applyLegalGradesForNewYear($db, $empId, $y1, $y2) {
    $e = $db->prepare("SELECT employee_type, current_grade FROM employees WHERE id = ?");
    $e->execute([$empId]);
    $e = $e->fetch(PDO::FETCH_ASSOC);
    if (!$e || $e['employee_type'] !== 'enseignant_titulaire') return 0;

    $ordDate = sprintf('%04d-10-01', $y1);  // تشرين الأول للسنة الجديدة
    $excDate = sprintf('%04d-01-01', $y2);  // كانون الثاني للسنة الجديدة
    $ordNote = 'تدرّج عادي سنوي (فتح السنة)';
    $excNote = 'درجات استثنائية بالقانون (فتح السنة)';

    // الأساس = درجته كما رتّبها المستخدم بنهاية السنة السابقة (آخر صفّ قبل 1/10 — يشمل الزيادات اليدوية)
    // (زيادة يدوية بتاريخ 1/10 نفسه — الافتراضي بنموذج الدرجة اليدوية — تُحسب ضمن الأساس فلا تضيع)
    $rs = $db->prepare("SELECT grade_after FROM employee_grade_history WHERE employee_id=? AND grade_after>=1 AND (change_date<? OR (change_date=? AND reason='manual')) ORDER BY change_date DESC, id DESC LIMIT 1");
    $rs->execute([$empId, $ordDate, $ordDate]);
    $running = $rs->fetchColumn();
    $running = ($running === false || $running === null) ? (float)$e['current_grade'] : (float)$running;

    // ما يضيفه القانون لهذه السنة (بلا كتابة): فرق نهاية السنة الجديدة عن نهاية السنة السابقة — مستقلّ عن الدرجة المخزّنة
    try {
        $prev = buildLegalGradeHistory($empId, sprintf('%04d-09-30', $y1), true); // cAY = y1-1 (نهاية السنة السابقة)
        $new  = buildLegalGradeHistory($empId, sprintf('%04d-09-30', $y2), true); // cAY = y1   (نهاية السنة الجديدة)
    } catch (Exception $ex) { return 0; }
    $ordDelta = max(0.0, round((float)$new['ordinary']    - (float)$prev['ordinary'], 1));
    $excDelta = max(0.0, round((float)$new['exceptional'] - (float)$prev['exceptional'], 1));

    // الصفوف المستحقّة (تسلسل: العادية بتشرين ثم الاستثنائية بكانون، بسقف 52)
    $want = []; $g = $running;
    if ($ordDelta > 0 && $g < 52) { $after = min(52.0, round($g + $ordDelta, 1)); if ($after > $g) { $want[] = [$ordDate, $g, $after, 'biennial_promotion', $ordNote]; $g = $after; } }
    if ($excDelta > 0 && $g < 52) { $after = min(52.0, round($g + $excDelta, 1)); if ($after > $g) { $want[] = [$excDate, $g, $after, 'exceptional', $excNote]; $g = $after; } }

    // الصفوف الموجودة بهذين التاريخين:
    //  - reason='manual' = زيادة يدوية من المستخدم (تبقى، ولا تمنع التدرّج فوقها)
    //  - «(فتح السنة)» = آلية من هنا: مطابقة للمستحقّ ⇒ لا شيء؛ غير مطابقة (قاعدة قديمة) ⇒ تُستبدَل؛
    //    لمسها المستخدم (counted=0، أو delta ≠ المقدار المكتوب بالملاحظة [+x]) ⇒ تُترَك
    //  - أي صفّ آخر (بناء قانوني/إدخال يدوي بغير reason) = المستخدم أو القانون رتّب هذا التاريخ ⇒ لا نلمس شيئاً
    $ex = $db->prepare("SELECT * FROM employee_grade_history WHERE employee_id=? AND change_date IN (?,?) ORDER BY change_date, id");
    $ex->execute([$empId, $ordDate, $excDate]);
    $existing = []; $hasManualAt = false;
    foreach ($ex->fetchAll(PDO::FETCH_ASSOC) as $r) {
        if ($r['reason'] === 'manual') { $hasManualAt = true; continue; }
        if ((int)($r['user_edited'] ?? 0) === 1) return 0; // 🏆 لمسها المستخدم بيده — لا نلمس شيئاً
        if (mb_strpos((string)$r['notes'], '(فتح السنة)') === false) return 0;
        if ((int)$r['counted'] !== 1) return 0;
        if (preg_match('/\[\+([0-9.]+)\]/', (string)$r['notes'], $mm) && $r['delta'] !== null && abs((float)$r['delta'] - (float)$mm[1]) >= 0.01) return 0;
        $existing[] = $r;
    }
    if ($existing) {
        $same = count($existing) === count($want);
        if ($same) foreach ($existing as $i => $r) {
            if ($r['change_date'] !== $want[$i][0] || abs((float)$r['grade_before'] - $want[$i][1]) >= 0.01 || abs((float)$r['grade_after'] - $want[$i][2]) >= 0.01) { $same = false; break; }
        }
        if ($same) return 0;
        if (function_exists('msaGhBulkDrop')) msaGhBulkDrop(); $del = $db->prepare("DELETE FROM employee_grade_history WHERE id=?");
        foreach ($existing as $r) $del->execute([(int)$r['id']]);
    }
    if (!$want) return 0;

    if (function_exists('msaGhBulkDrop')) msaGhBulkDrop(); $ins = $db->prepare("INSERT INTO employee_grade_history (employee_id,grade_before,grade_after,delta,counted,change_date,reason,notes) VALUES (?,?,?,?,1,?,?,?)");
    foreach ($want as [$d, $b, $a, $reason, $note]) { $dl = round($a - $b, 1); $ins->execute([$empId, $b, $a, $dl, $d, $reason, $note . ' [+' . $dl . ']']); }
    // زيادة يدوية بنفس التاريخين، أو صفوف لاحقة (درجة يدوية بتاريخ أبعد) بعد استبدال: أعِد ربط السلسلة من الـdelta
    // (فقط لسجلّ مرتكز على صفّ الترسيم — وإلا لا يُلمَس حتى لا تُصفَّر current_grade)
    $later = $db->prepare("SELECT COUNT(*) FROM employee_grade_history WHERE employee_id=? AND change_date>?");
    $later->execute([$empId, $excDate]);
    if ($hasManualAt || ($existing && (int)$later->fetchColumn() > 0)) {
        $anch = $db->prepare("SELECT COUNT(*) FROM employee_grade_history WHERE employee_id=? AND reason='titularization'");
        $anch->execute([$empId]);
        if ((int)$anch->fetchColumn() > 0) { try { rechainGradeHistory($empId); } catch (Throwable $t) {} }
    }
    return count($want);
}

/**
 * عدد درجات **قانون 2017** الاستثنائية لأستاذ معيّن (شطور مشروطة حسب ورقة المستخدم):
 *  - دخل الملاك **قبل 1/1/2010** (أي شهادة) → **6 درجات**.
 *  - دخل الملاك **1/1/2010 → 30/9/2017**: قسم ثاني → **6**؛ إجازة جامعية أو جاردينير ب.ت أو جاردينير ت.س → **2**.
 *  - غير ذلك (دخل بعد 30/9/2017، أو إجازة تعليمية/كابس في نافذة 2010-2017) → **0** (لا ينطبق).
 * يُحتسب على تاريخ **دخول الملاك** (titularization_date، واحتياطاً hire_date+سنتين).
 */
function law2017GradesFor($emp) {
    $titul = !empty($emp['titularization_date'])
        ? $emp['titularization_date']
        : (!empty($emp['hire_date']) ? date('Y-m-d', strtotime($emp['hire_date'] . ' +2 years')) : null);
    if (!$titul) return 0.0;
    $t = strtotime($titul);
    if ($t < strtotime('2010-01-01')) return 6.0;                 // ملاك قبل 2010 → 6 لكل الشهادات
    if ($t <= strtotime('2017-09-30')) {                          // ملاك 2010 → 30/9/2017
        if ($emp['diploma'] === 'qsm2_thanawiya') return 6.0;
        if (in_array($emp['diploma'], ['ijaza_jamiya', 'jardinier_bt', 'jardinier_ts'], true)) return 2.0;
        return 0.0;
    }
    return 0.0;                                                   // ملاك بعد 30/9/2017 → قانون 2017 لا ينطبق
}

/**
 * عدد درجات قانون استثنائي لأستاذ معيّن: قانون 2017 مشروط (law2017GradesFor)، وإلا القيمة الثابتة.
 */
function lawGradesForEmployee($law, $emp) {
    $ln = (string)$law['law_number'];
    if ($ln === '2017') return law2017GradesFor($emp);
    // القوانين التاريخية 244/102/223 لا تنطبق على أستاذ نظام 4+4+2 (بديلها) — نفس حدّ buildLegalGradeHistory.
    if (in_array($ln, ['244', '102', '223'], true) && isNewSystemTeacher($emp)) return 0.0;
    return (float)$law['grades_count'];
}

/**
 * وحدات درجة استثنائية **لم تُعطَ بعد** لأستاذ عن قانون معيّن (لعرضها بشك-مارك فاضي + منحها فردياً).
 * = (مجموع درجات القانون لهذا الأستاذ) − (المُعطى فعلاً)، مقسوماً وحداتٍ مفردة (+1 والكسر ½).
 * يرجّع مصفوفة [['delta'=>1.0|0.5, 'date'=>'YYYY-01-01'], ...]. فارغة = القانون مُعطى كاملاً أو لا ينطبق.
 * التاريخ الافتراضي يتدرّج سنةً بسنة من التاريخ القانوني بعد ما أُعطي منه (والمستخدم يعدّله كما يشاء).
 */
function exceptionalGrantUnits($emp, $law) {
    $total = lawGradesForEmployee($law, $emp);
    if ($total <= 0) return [];
    $db = getDB();
    $q = $db->quote((string)$law['law_number']);
    $id = (int)$emp['id'];
    $granted = (float)$db->query("SELECT COALESCE(SUM(COALESCE(delta, grade_after-grade_before)),0)
                                  FROM employee_grade_history WHERE employee_id=$id AND law_reference=$q")->fetchColumn();
    $grantedCount = (int)$db->query("SELECT COUNT(*) FROM employee_grade_history WHERE employee_id=$id AND law_reference=$q")->fetchColumn();
    $remaining = round($total - $granted, 1);
    if ($remaining <= 0.001) return [];
    $base = exceptionalLawEffectiveDate($law, tenureReferenceDate($emp));
    $baseYear = (int)date('Y', strtotime($base));
    $out = [];
    foreach (splitGradeUnits($remaining) as $i => $u) {
        $out[] = ['delta' => $u, 'date' => ($baseYear + $grantedCount + $i) . '-01-01'];
    }
    return $out;
}

/**
 * Apply exceptional grades law
 * @param string|null $dateOverride تاريخ منح مختار من المستخدم (Y-m-d)؛ إن غاب = التاريخ القانوني التلقائي.
 */
function applyExceptionalLaw($employeeId, $lawNumber, $dateOverride = null) {
    $stmt = getDB()->prepare("SELECT * FROM exceptional_grades_laws WHERE law_number = ? AND is_active = 1");
    $stmt->execute([$lawNumber]);
    $law = $stmt->fetch();
    if (!$law) throw new Exception("Law not found");
    
    $stmt = getDB()->prepare("SELECT * FROM employees WHERE id = ?");
    $stmt->execute([$employeeId]);
    $emp = $stmt->fetch();
    if (!$emp) throw new Exception("Employee not found");
    
    // Check if already applied
    $stmt = getDB()->prepare("SELECT COUNT(*) FROM employee_grade_history WHERE employee_id = ? AND law_reference = ?");
    $stmt->execute([$employeeId, $lawNumber]);
    if ($stmt->fetchColumn() > 0) {
        throw new Exception("Law $lawNumber déjà appliquée à cet employé");
    }
    
    $gradesToAdd = lawGradesForEmployee($law, $emp); // يدعم 4.5 (نصف درجة) + قانون 2017 المشروط (6/2)
    if ($gradesToAdd <= 0) throw new Exception("قانون $lawNumber لا ينطبق على هذا الأستاذ (0 درجة)");
    $newGrade = min(52, (float)$emp['current_grade'] + $gradesToAdd);
    
    getDB()->beginTransaction();
    try {
        $stmt = getDB()->prepare("UPDATE employees SET current_grade = ? WHERE id = ?");
        $stmt->execute([$newGrade, $employeeId]);
        
        $reason = 'exceptional_law_' . $lawNumber;
        // التاريخ: المختار من المستخدم إن وُجد وصحيح، وإلا 1/1 (كانون الثاني) بسنة بعد التثبيت.
        $excDate = ($dateOverride && strtotime($dateOverride))
            ? date('Y-m-d', strtotime($dateOverride))
            : exceptionalLawEffectiveDate($law, tenureReferenceDate($emp));
        // 🔵 نكتب كل درجة **مفردة** (+1، والكسر الأخير ½) صفّاً مستقلاً بـcounted=1 وdelta ثابت —
        //    ليطابق نموذج «كل درجة لحالها». المجموع = gradesToAdd. (المستخدم يعدّل التواريخ فردياً لاحقاً.)
        if (function_exists('msaGhBulkDrop')) msaGhBulkDrop(); $ins = getDB()->prepare("INSERT INTO employee_grade_history (employee_id, grade_before, grade_after, delta, counted, change_date, reason, law_reference, notes) VALUES (?, ?, ?, ?, 1, ?, ?, ?, ?)");
        $run = (float)$emp['current_grade'];
        foreach (splitGradeUnits($gradesToAdd) as $u) {
            $b = $run; $a = min(52, round($run + $u, 1));
            if ($a == $b) continue;                    // بلغ السقف 52
            $ins->execute([$employeeId, $b, $a, $u, $excDate, $reason, $lawNumber, $law['description_ar']]);
            $run = $a;
        }
        getDB()->prepare("UPDATE employees SET current_grade = ? WHERE id = ?")->execute([$run, $employeeId]);
        getDB()->commit();
        return ['old_grade' => $emp['current_grade'], 'new_grade' => $run, 'grades_added' => $gradesToAdd];
    } catch (Exception $e) {
        getDB()->rollBack();
        throw $e;
    }
}

/**
 * إلغاء درجة استثنائية عن أستاذ (عكس applyExceptionalLaw): يحذف صفّ السجلّ ذا law_reference
 * ويُنقص الدرجة الحالية بمقدار درجات القانون. يُستعمل من «تابلو الدرجات الاستثنائية» (تشيك مارك)
 * ليتحكّم المستخدم بإعطاء/منع كل درجة استثنائية لكل أستاذ.
 */
function removeExceptionalLaw($employeeId, $lawNumber) {
    $db = getDB();
    $stmt = $db->prepare("SELECT * FROM exceptional_grades_laws WHERE law_number = ?");
    $stmt->execute([$lawNumber]);
    $law = $stmt->fetch();
    if (!$law) throw new Exception("Law not found");

    // الفرق الفعلي من صفّ السجلّ (يضمن إلغاء صحيح حتى للقوانين المشروطة متل 2017 = 6/2)
    $stmt = $db->prepare("SELECT (grade_after - grade_before) FROM employee_grade_history WHERE employee_id = ? AND law_reference = ?");
    $stmt->execute([$employeeId, $lawNumber]);
    $delta = $stmt->fetchColumn();
    if ($delta === false) return false; // غير مطبّقة أصلاً
    $delta = (float)$delta;

    $stmt = $db->prepare("SELECT current_grade FROM employees WHERE id = ?");
    $stmt->execute([$employeeId]);
    $cur = (float)$stmt->fetchColumn();
    $newGrade = max(1, $cur - $delta);

    $db->beginTransaction();
    try {
        if (function_exists('msaGhBulkDrop')) msaGhBulkDrop(); $db->prepare("DELETE FROM employee_grade_history WHERE employee_id = ? AND law_reference = ?")->execute([$employeeId, $lawNumber]);
        $db->prepare("UPDATE employees SET current_grade = ? WHERE id = ?")->execute([$newGrade, $employeeId]);
        $db->commit();
        return ['old_grade' => $cur, 'new_grade' => $newGrade, 'grades_removed' => $delta];
    } catch (Exception $e) {
        $db->rollBack();
        throw $e;
    }
}

/**
 * ترقية تلقائية (التدرّج +1) لكل أساتذة الملاك المستحقّين في مدرسة واحدة عن سنة واحدة (1/10/$year).
 * «كل مدرسة بمدرستها وكل سنة بسنتها»: يعالج $schoolId واحدة و$year واحدة فقط.
 *  - مستحقّ هذه السنة = (السنة − سنة الترسيم) موجبة وزوجية (دورة كل سنتين).
 *  - idempotent: يتخطّى من سبق أن أخذ تدرّجاً مسجّلاً بتاريخ 1/10 لهذه السنة.
 *  - حماية من الازدواج: يرفض أي سنة ≤ السنة المرجعية (الدرجات الحالية منقولة من
 *    البرنامج القديم ومحسوبة لغاية 1/10/2025) حتى لا تُضاف درجات محسوبة أصلاً.
 * يعيد ['promoted','not_due','already','max'].
 */
function autoPromoteSchoolYear($schoolId, $year) {
    $schoolId = (int)$schoolId;
    $year = (int)$year;
    $baseline = (int)getSetting('grades_baseline_year', 2025);
    if ($year <= $baseline) {
        throw new Exception("السنة $year محسوبة مسبقاً ضمن الدرجات الحالية (المرجع $baseline). اختر سنة أكبر من $baseline.");
    }
    $db = getDB();
    $stmt = $db->prepare(
        "SELECT id, current_grade, titularization_date FROM employees
         WHERE school_id = ? AND employee_type = 'enseignant_titulaire'
           AND is_deleted = 0 AND status = 'actif' AND titularization_date IS NOT NULL"
    );
    $stmt->execute([$schoolId]);
    $rows = $stmt->fetchAll();

    $chk = $db->prepare(
        "SELECT COUNT(*) FROM employee_grade_history
         WHERE employee_id = ? AND reason = 'biennial_promotion' AND change_date = ?"
    );
    $changeDate = sprintf('%04d-10-01', $year);

    $res = ['promoted' => 0, 'not_due' => 0, 'already' => 0, 'max' => 0];
    foreach ($rows as $e) {
        $titYear = (int)substr((string)$e['titularization_date'], 0, 4);
        $diff = $year - $titYear;
        if ($diff <= 0 || ($diff % 2) !== 0) { $res['not_due']++; continue; }
        if ((float)$e['current_grade'] >= 52)  { $res['max']++; continue; }
        $chk->execute([$e['id'], $changeDate]);
        if ((int)$chk->fetchColumn() > 0)      { $res['already']++; continue; }
        $r = applyBiennialPromotion($e['id'], false, $year);
        if ($r !== false) { $res['promoted']++; } else { $res['not_due']++; }
    }
    return $res;
}
