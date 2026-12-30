<?php

// Error messages shared by every API area (code => Arabic message). Admin-only codes: lang/ar/admin.php.
return [
    // generic (rendered by bootstrap/app.php for every area)
    'unauthenticated' => 'يرجى تسجيل الدخول للمتابعة.',
    'invalid_credentials' => 'البريد الإلكتروني أو كلمة المرور غير صحيحة.',
    'forbidden' => 'لا تملك صلاحية تنفيذ هذا الإجراء.',
    'conflict' => 'لا يمكن تنفيذ هذا الإجراء في الحالة الحالية.',
    'unprocessable' => 'تعذّر تنفيذ الطلب. يرجى مراجعة البيانات المدخلة.',
    'domain_error' => 'تعذّر تنفيذ الطلب.',
    'invalid_or_expired_link' => 'هذا الرابط غير صالح أو انتهت صلاحيته.',
    'too_many_requests' => 'طلبات كثيرة. يرجى المحاولة بعد :seconds ثانية.',
    'too_many_attempts' => 'محاولات دخول خاطئة كثيرة. يرجى المحاولة بعد :seconds ثانية.',
    'method_not_allowed' => 'طريقة الطلب غير مسموحة.',
    'http_error' => 'تعذّر تنفيذ الطلب.',
    'server_error' => 'حدث خطأ في الخادم. يرجى المحاولة لاحقاً.',
    'https_required' => 'يجب استخدام اتصال آمن (HTTPS).',
    'invalid_idempotency_key' => 'مفتاح Idempotency-Key غير صالح: من 8 إلى 100 حرف من الأحرف والأرقام و _ . : -',
    'idempotency_key_reused' => 'استُخدم مفتاح Idempotency-Key هذا لطلب مختلف.',
    'idempotency_in_progress' => 'طلب بالمفتاح نفسه ما زال قيد المعالجة.',

    'not_found' => 'العنصر المطلوب غير موجود.',
    'not_verified' => 'يجب توثيق حسابك قبل استخدام هذه الميزة.',
    'already_verified' => 'حسابك موثّق بالفعل.',
    'verification_pending' => 'لديك طلب توثيق بانتظار المراجعة.',

    // credits and course picking
    'course_already_chosen' => 'تم اختيار مقرر لهذا الرصيد مسبقاً ولا يمكن تغييره.',
    'subscription_expired' => 'انتهت صلاحية هذا الرصيد.',
    'subscription_held' => 'هذا الرصيد معلّق حالياً. يرجى التواصل مع الدعم.',
    'course_not_chosen' => 'يجب اختيار مقرر لهذا الرصيد أولاً.',
    'course_not_available' => 'هذا المقرر غير متاح لجامعتك أو سنتك الدراسية.',
    'course_already_held' => 'لديك رصيد ساري لهذا المقرر مسبقاً.',

    // free course
    'no_current_term' => 'لا يوجد فصل دراسي مفتوح الآن، لذلك لا يمكن اختيار مادة مجانية.',
    'course_count_mismatch' => 'اختر عدد المواد الذي تفتحه البطاقة: :count.',
    'free_course_in_card' => 'مادتك المجانية صارت ضمن بطاقتك، لذلك لا يمكن تغييرها.',
    'free_course_locked' => 'نشرت مهمة في مادتك المجانية، لذلك لا يمكن تغييرها هذا الفصل.',

    // tasks
    'task_not_in_course' => 'هذه الحالة لا تتبع المقرر المختار.',
    'task_already_added' => 'أضفت هذه الحالة إلى هذا المقرر مسبقاً.',
    'required_patients_out_of_range' => 'عدد المرضى يجب أن يكون بين 1 و :max.',
    'required_patients_below_seats' => 'لا يمكن أن يقل عدد المرضى عن عدد المقاعد المحجوزة حالياً (:seats).',
    'task_has_bookings' => 'لا يمكن حذف حالة لديها حجوزات.',
    'too_many_images' => 'الحد الأقصى :max صور لكل حالة.',
    'invalid_image' => 'تعذّرت قراءة الصورة. يرجى رفع صورة JPEG أو PNG أو WebP صالحة.',
    'image_too_large' => 'أبعاد الصورة كبيرة جداً.',

    // bookings
    'booking_blocked' => 'لا يمكنك الحجز حالياً بسبب تكرار الإلغاء هذا الشهر. يمكنك الحجز مجدداً بدءاً من :until.',
    'medical_profile_required' => 'يرجى تعبئة الاستمارة الطبية قبل الحجز.',
    'active_booking_exists' => 'لديك حجز نشط بالفعل. يمكنك الحجز مجدداً بعد انتهائه أو إلغائه.',
    'task_not_found' => 'هذه الحالة غير متاحة.',
    'task_unavailable' => 'لا توجد أماكن شاغرة في هذه الحالة حالياً.',
    'booking_expired' => 'انتهت مهلة الرد على هذا الحجز.',
    'invalid_booking_state' => 'لا يمكن تنفيذ هذا الإجراء على حجز حالته الحالية: :status.',
    'subscription_not_usable' => 'لا يمكن قبول حجوزات جديدة: الرصيد منتهي الصلاحية أو معلّق.',

    // waiting list
    'treatment_unknown' => 'هذا العلاج غير متاح في الجامعات المسجّلة.',
    'whatsapp_consent_required' => 'يلزم أن توافق على التواصل بواتساب لحفظ دورك.',
    'already_waiting' => 'لديك دور محفوظ بالفعل. تجده في «حجوزاتي».',
    'seats_available' => 'توفر مقعد لهذا العلاج الآن. يمكنك حجزه مباشرة من البحث.',
    'queue_first_unavailable' => 'لا يمكن حفظ دور في أول القائمة لهذا الحجز.',
    'turn_ended' => 'هذا الدور لم يعد قائماً.',
    'offer_expired' => 'انتهت مهلة تأكيد المقعد، فانتقل لمن بعدك.',
    'offer_not_open' => 'لا يوجد مقعد محجوز لك في هذا الدور الآن.',
    'offer_withdrawn' => 'لم يعد هذا المقعد متاحاً. دورك محفوظ ونتواصل معك حين يتوفر مقعد آخر.',

    'report_already_open' => 'لديك بلاغ مفتوح على هذا الحجز بالفعل.',
];
