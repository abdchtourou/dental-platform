/**
 * Mock content copied from the Figma frames, used ONLY by the dev component gallery (/_ui, not in
 * production builds) to compare the shared components with the frames side by side. Not product copy:
 * product strings live in src/i18n/ar.ts.
 */
import type { JourneyStep } from '@/components/domain/JourneyStepper.vue'

export const batchRows = [
  {
    code: 'B-1045',
    university: 'جامعة حلب',
    tier: 'اشتراك ٣ مواد',
    quantity: 500,
    stage: 'generated',
    office: null,
    activated: null,
  },
  {
    code: 'B-1044',
    university: 'جامعة دمشق',
    tier: 'اشتراك مقرر واحد',
    quantity: 1500,
    stage: 'printed',
    office: null,
    activated: null,
  },
  {
    code: 'B-1042',
    university: 'جامعة دمشق',
    tier: 'اشتراك ٣ مواد',
    quantity: 1000,
    stage: 'delivered',
    office: 'مكتب النور',
    activated: 623,
  },
  {
    code: 'B-1039',
    university: 'جامعة دمشق',
    tier: 'اشتراك ٣ مواد',
    quantity: 750,
    stage: 'disabled',
    office: 'مكتب الياسمين',
    activated: 135,
  },
]

export const journeySteps: JourneyStep[] = [
  { key: 'courses', title: 'المقررات والمهام', subtitle: '٣ مقرر', state: 'done' },
  { key: 'tiers', title: 'فئات البطاقات', subtitle: '١ فئة', state: 'done' },
  { key: 'offices', title: 'مكتب توزيع', subtitle: 'لا مكاتب', state: 'current' },
  { key: 'batch', title: 'توليد دفعة', subtitle: '١ دفعة', state: 'done' },
  { key: 'print', title: 'الطباعة', subtitle: 'تمت', state: 'done' },
  { key: 'deliver', title: 'التسليم لمكتب', subtitle: 'B-1046 بانتظاره', state: 'upcoming' },
  { key: 'activate', title: 'أول تفعيل', subtitle: 'لا تفعيلات', state: 'upcoming' },
]

export const text = {
  pageTitle: 'الدفعات',
  pageDescription:
    'كل دفعة تمرّ بثلاث مراحل: توليد ← طباعة ← تسليم لمكتب. البطاقة لا تُفعَّل قبل التسليم.',
  newBatch: 'دفعة جديدة',
  chips: [
    { value: 'all', label: 'الكل', count: 8 },
    { value: 'print', label: 'بانتظار الطباعة', count: 1 },
    { value: 'deliver', label: 'بانتظار التسليم', count: 2 },
    { value: 'offices', label: 'لدى المكاتب', count: 4 },
  ],
  columns: {
    code: 'الدفعة',
    university: 'الجامعة',
    tier: 'الفئة',
    quantity: 'الكمية',
    stage: 'المرحلة',
    office: 'المكتب',
    activated: 'مفعّلة',
    next: 'الخطوة التالية',
  },
  stages: {
    generated: 'مولّدة',
    printed: 'مطبوعة',
    delivered: 'لدى المكتب',
    disabled: 'معطّلة',
  } as Record<string, string>,
  disableAction: 'تعطيل الدفعة',
  reason: 'السبب',
  journeyTitle: 'مسار تشغيل الجامعة',
  exportForPrint: 'تصدير للطبع',
  deliver: 'تسليم لمكتب',
  details: 'التفاصيل',
  next: {
    title: 'مكتب توزيع',
    description: 'المكتب يستلم البطاقات المطبوعة ويبيعها للطلاب.',
    actionLabel: 'أضف مكتباً',
  },
  modalTitle: 'إضافة جامعة',
  universityName: 'اسم الجامعة',
  prefix: 'البادئة (٢–٤ أحرف لاتينية)',
  city: 'المدينة',
  prefixHint: 'البادئة تُطبع على كل بطاقة، وتُقفل بعد أول دفعة.',
  prefixError: 'البادئة من ٢ إلى ٤ أحرف لاتينية، مثل HMA.',
  addAndContinue: 'إضافة والمتابعة',
  drawerTitle: 'الدفعة B-1045',
  exportWarning:
    'الملف يُصدَّر مرة واحدة فقط ويتضمّن الرموز السرّية. بعد التصدير لا يبقى في النظام إلا بصمتها.',
  dealType: 'نوع التعامل',
  deals: [
    {
      value: 'consignment',
      title: 'أمانة',
      description: 'يستلم البطاقات بلا دفع، ويُحتسب عليه سعرها ناقص العمولة عند تفعيل كل بطاقة.',
    },
    {
      value: 'prepaid',
      title: 'بيع مسبق',
      description: 'يدفع ثمن الدفعة كاملة ناقص العمولة عند الاستلام.',
    },
  ],
  acceptActivation: 'قبول تفعيل البطاقات',
  acceptActivationHint: 'عند الإيقاف تُرفض كل محاولات التفعيل لطلاب هذه الجامعة فوراً.',
  stats: [
    { label: 'تفعيلات هذا الشهر', value: '٢٬٤١٠' },
    { label: 'مستحق على المكاتب', value: '٣١٫١', unit: 'مليون ل.س' },
    { label: 'طلاب موثّقون', value: '٣٬٢٥٥' },
    { label: 'نسبة التفعيل', value: '٥٠٪' },
  ],
  tabs: [
    { value: 'courses', label: 'المقررات والمهام', count: 3 },
    { value: 'tiers', label: 'فئات البطاقات', count: 1 },
    { value: 'batches', label: 'الدفعات', count: 1 },
    { value: 'settings', label: 'الإعدادات' },
  ],
  wizardTitle: 'دفعة جديدة',
  wizardSteps: [{ title: 'الجامعة والفئة' }, { title: 'الكمية' }, { title: 'المراجعة' }],
  generate: 'توليد',
  empty: 'لا توجد بطاقة بهذا الرقم. تأكد من البادئة والأرقام، مثل DMS-002400.',
  amount: 'المبلغ',
  serial: 'الرقم التسلسلي',
}
