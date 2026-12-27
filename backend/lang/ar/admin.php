<?php

/*
| Admin panel messages (code => Arabic text). Clients branch on `code`; the panel may show
| `message` as is. Keys that are not error codes (e.g. *_link_invalid, batch_* states) are
| alternative texts for a shared code: see AppError::admin($code, ..., messageKey: ...).
*/
return [
    // sign-in, account, MFA
    'account_disabled' => 'تم إيقاف هذا الحساب.',
    'mfa_required' => 'يجب إعداد التحقق بخطوتين أولاً.',
    'mfa_already_enabled' => 'التحقق بخطوتين مفعّل بالفعل لهذا الحساب.',
    'mfa_setup_missing' => 'ابدأ إعداد التحقق بخطوتين أولاً.',
    'mfa_code_invalid' => 'الرمز غير صحيح.',
    'mfa_challenge_locked' => 'رموز خاطئة كثيرة. يرجى تسجيل الدخول من جديد.',
    'mfa_challenge_invalid' => 'انتهت صلاحية خطوة الدخول هذه. يرجى تسجيل الدخول من جديد.',
    'mfa_enforced' => 'التحقق بخطوتين إلزامي لدورك.',
    'mfa_not_enabled' => 'التحقق بخطوتين غير مفعّل.',
    'cannot_reset_own_mfa' => 'لا يمكنك إعادة ضبط التحقق بخطوتين لحسابك. اطلب ذلك من مدير عام آخر.',
    'cannot_change_own_access' => 'لا يمكنك تغيير دورك أو إيقاف حسابك بنفسك.',
    'last_super_admin' => 'هذا آخر مدير عام نشط. رقِّ مستخدماً آخر أو فعّله أولاً.',
    'current_password_incorrect' => 'كلمة المرور الحالية غير صحيحة.',
    'password_unchanged' => 'يجب أن تختلف كلمة المرور الجديدة عن الحالية.',
    'password_changed' => 'تم تغيير كلمة المرور.',

    // catalog
    'prefix_locked' => 'لا يمكن تغيير البادئة بعد إنشاء أول دفعة.',
    'university_in_use' => 'لا يمكن حذف جامعة لديها مقررات أو طلاب أو فئات أو مكاتب أو دفعات.',
    'university_deleted' => 'تم حذف الجامعة.',
    'task_in_use' => 'لا يمكن حذف حالة استخدمها طالب.',
    'course_in_use' => 'لا يمكن تغيير السنة الدراسية لمقرر مستخدم في رصيد طالب.',
    'tier_in_use' => 'لا يمكن تغيير عدد المقررات أو السعر أو العمولة لفئة مستخدمة في دفعة.',
    'course_required' => 'أضف مقرراً واحداً على الأقل لهذه الجامعة أولاً.',
    'course_count_too_high' => 'عدد المقررات لا يمكن أن يتجاوز عدد مقررات الجامعة (:available).',
    'commission_not_below_price' => 'يجب أن تكون عمولة المكتب أقل من السعر.',
    'deal_type_locked' => 'لا يمكن تغيير نوع التعامل بعد أن استلم المكتب دفعات.',

    // batches
    'invalid_batch_state' => 'لا يمكن تنفيذ هذا الإجراء على الدفعة :code في مرحلتها الحالية.',
    'batch_not_awaiting_approval' => 'الدفعة :code ليست بانتظار الاعتماد.',
    'batch_still_generating' => 'الدفعة :code ما زالت قيد التوليد. انتظر انتهاءها (أو أعد التوليد) قبل إيقافها.',
    'batch_not_stuck_generating' => 'لا يمكن إعادة التوليد إلا لدفعة عالقة في مرحلة التوليد.',
    'self_approval_forbidden' => 'يجب أن يعتمد الدفعة الكبيرة مستخدم غير الذي أنشأها.',
    'university_has_no_tiers' => 'أضف فئة بطاقات لهذه الجامعة قبل إنشاء الدفعات.',
    'tier_not_in_university' => 'هذه الفئة لا تتبع الجامعة المختارة.',
    'serial_space_exhausted' => 'بقي :left رقم تسلسلي فقط للبادئة :prefix.',
    'export_format_not_supported' => 'التصدير متاح بصيغة CSV فقط حالياً.',
    'batch_already_exported' => 'صُدّرت الدفعة :code مسبقاً بتاريخ :date. لا تُصدَّر الرموز مرتين: إن فُقد الملف أوقف الدفعة وأنشئ دفعة جديدة.',
    'batch_secrets_missing' => 'رموز الدفعة :code غير متوفرة. أوقف الدفعة وأنشئ دفعة جديدة.',
    'export_already_downloaded' => 'نُزّل هذا الملف مسبقاً. رابط التصدير يعمل مرة واحدة فقط.',
    'export_expired' => 'انتهت صلاحية رابط التنزيل وحُذف الملف.',
    'download_link_invalid' => 'رابط التنزيل هذا لم يعد صالحاً.',
    'no_office' => 'لا يوجد مكتب لجامعة :university بعد. أضف مكتباً ثم سلّم الدفعة.',
    'office_required' => 'اختر المكتب الذي يستلم هذه الدفعة.',
    'office_not_in_university' => 'هذا المكتب لا يتبع جامعة الدفعة.',
    'disable_confirm_required' => 'أرسل "confirm": true لإيقاف هذه الدفعة. ستتوقف البطاقات غير المفعّلة عن العمل.',
    'warning_prefix_will_lock' => 'هذه أول دفعة لجامعة :university: ستُقفل البادئة :prefix نهائياً.',
    'warning_requires_approval' => 'دفعة كبيرة: يجب اعتمادها قبل توليد البطاقات.',
    'warning_activation_paused' => 'هذه الجامعة لا تقبل التفعيل حالياً.',

    // card lookup
    'card_not_found' => 'لا توجد بطاقة بالرقم :serial. صيغة الرقم مثل DM-000123 (من 2 إلى 4 أحرف، شرطة اختيارية، حتى 6 أرقام).',
    'invalid_serial_format' => 'رقم البطاقة غير صالح. صيغة الرقم مثل DM-000123 (من 2 إلى 4 أحرف، شرطة اختيارية، حتى 6 أرقام).',

    // finance
    'receipt_already_used' => 'الإيصال :receipt مسجّل مسبقاً كدفعة.',
    'adjustment_amount_zero' => 'لا يمكن أن تكون قيمة التسوية صفراً.',

    // terms
    'term_end_before_start' => 'نهاية الفصل يجب أن تكون بعد بدايته.',
    'term_end_in_past' => 'نهاية الفصل لا يمكن أن تكون قبل اليوم.',
    'term_overlaps' => 'التواريخ تتداخل مع «:name».',
    'term_ended' => 'انتهى هذا الفصل، ولا يمكن تغيير تواريخه.',

    // students
    'course_not_in_university' => 'هذا المقرر لا يتبع جامعة الطالب.',
    'course_inactive' => 'هذا المقرر غير نشط.',
    'manual_credit_cap_reached' => 'لدى الطالب :count رصيد يدوي، ودورك يسمح بـ :cap كحد أقصى. اطلب ذلك من مدقق أو مدير عام.',
    'course_already_held' => 'لدى الطالب رصيد ساري لهذا المقرر.',
    'same_university' => 'الطالب مسجّل في هذه الجامعة بالفعل.',
    'card_visibility_unchanged_visible' => 'بطاقة الطالب ظاهرة للمرضى بالفعل.',
    'card_visibility_unchanged_hidden' => 'بطاقة الطالب مخفية عن المرضى بالفعل.',
    'manual_credit_reason_invalid' => 'السبب يجب أن يكون أحد: :reasons',

    // verification, monitoring, reports
    'verification_already_decided' => 'تم البت في هذا الطلب مسبقاً بتاريخ :date.',
    'verification_reason_required' => 'الرفض يحتاج سبباً: :reasons',
    'verification_reason_invalid' => 'سبب غير معروف. استخدم أحد: :reasons',
    'document_missing' => 'ملف الوثيقة لهذا الطلب غير موجود.',
    'document_link_invalid' => 'رابط الوثيقة هذا لم يعد صالحاً.',
    'alert_already_reviewed' => 'تمت مراجعة هذا التنبيه مسبقاً.',
    'report_closed' => 'هذا البلاغ مغلق بالفعل.',
    'report_action_invalid' => 'الإجراء يجب أن يكون أحد: :actions',

    // Labels returned next to their keys (the keys stay the contract).
    'manual_credit_reasons' => [
        'qr_unreadable' => 'رمز QR لا يُقرأ',
        'damaged_card' => 'بطاقة تالفة',
        'print_error' => 'خطأ طباعة',
    ],
    'roles' => [
        'super_admin' => 'مدير عام',
        'auditor' => 'مدقق',
        'support' => 'دعم',
    ],

    'contact_already_done' => 'سجّل زميل آخر التواصل مع هذا الشخص.',
    'contact_not_needed' => 'لم يعد هذا التواصل لازماً.',

    'needs_action' => [
        'pending_verifications' => 'طلبات توثيق بانتظار المراجعة',
        'batches_to_export' => 'دفعات مولّدة لم تُصدَّر للطباعة',
        'batches_to_deliver' => 'دفعات مطبوعة لم تُسلَّم',
        'open_reports' => 'بلاغات مرضى مفتوحة',
        'open_fraud_alerts' => 'تنبيهات احتيال مفتوحة',
        'overdue_offices' => 'مكاتب متأخرة في السداد',
    ],

    // Fraud alert text by type (details_ar). The English `details` stays for the log.
    'fraud' => [
        'repeated_failures' => 'لدى الطالب :student :failures محاولات تفعيل فاشلة خلال آخر :minutes دقيقة.',
        'device_frozen_student' => 'جُمّد الطالب :student حتى :until بعد :failures محاولات تفعيل فاشلة.',
        'device_frozen_device' => 'جُمّد الجهاز :device حتى :until بعد :failures محاولات تفعيل فاشلة.',
        'device_many_failures' => 'سُجّلت :failures محاولة تفعيل فاشلة من الجهاز :device عبر عدة حسابات خلال :minutes دقيقة.',
        'card_manual_blocked' => 'أُوقف الإدخال اليدوي للبطاقة :serial لمدة :hours ساعة بعد تكرار رموز احتياطية خاطئة.',
        'same_card_multiple_accounts' => 'حاول :students طلاب مختلفين تفعيل البطاقة :serial خلال :hours ساعة.',
        'other' => 'تنبيه أمني (:type).',
    ],
];
