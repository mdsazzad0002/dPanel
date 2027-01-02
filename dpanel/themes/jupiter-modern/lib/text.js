import { useI18n } from 'vue-i18n';

// Words of this theme that the panel's own translations do not have.
const TEXT = {
    en: {
        hosting: 'Hosting', platform: 'Platform', admin: 'Admin',
        domains: 'Domains', files: 'Files', databases: 'Databases', email: 'Email', software: 'Software', docker: 'Docker', metrics: 'Metrics',
        security: 'Security', ai: 'AI Gateway', advanced: 'Advanced', users: 'Users & Billing', preferences: 'Preferences',
        gatewayOnline: 'Edge Gateway Online', gatewayOffline: 'Edge Gateway Offline',
        quickTitle: 'Quick Software Install', quickText: 'Launch WordPress, runtimes or Docker stacks in seconds.', browse: 'Browse App Templates',
        cms: 'CMS', runtime: 'Runtime', templates: 'Templates', database: 'Database',
        aiText: 'Models, Chat & MCP', new: 'New', open: 'Open', running: 'Running', copy: 'Copy', copied: 'Copied',
    },
    bn: {
        hosting: 'হোস্টিং', platform: 'প্ল্যাটফর্ম', admin: 'অ্যাডমিন',
        domains: 'ডোমেইন', files: 'ফাইল', databases: 'ডাটাবেস', email: 'ইমেইল', software: 'সফটওয়্যার', docker: 'Docker', metrics: 'মেট্রিক্স',
        security: 'নিরাপত্তা', ai: 'AI গেটওয়ে', advanced: 'অ্যাডভান্সড', users: 'ইউজার ও বিলিং', preferences: 'পছন্দসমূহ',
        gatewayOnline: 'Edge Gateway চালু', gatewayOffline: 'Edge Gateway বন্ধ',
        quickTitle: 'দ্রুত সফটওয়্যার ইনস্টল', quickText: 'কয়েক সেকেন্ডে WordPress, রানটাইম বা Docker স্ট্যাক চালু করুন।', browse: 'অ্যাপ টেমপ্লেট দেখুন',
        cms: 'CMS', runtime: 'রানটাইম', templates: 'টেমপ্লেট', database: 'ডাটাবেস',
        aiText: 'মডেল, চ্যাট ও MCP', new: 'নতুন', open: 'খুলুন', running: 'চলছে', copy: 'কপি', copied: 'কপি হয়েছে',
    },
    hi: {
        hosting: 'होस्टिंग', platform: 'प्लेटफ़ॉर्म', admin: 'एडमिन',
        domains: 'डोमेन', files: 'फ़ाइलें', databases: 'डेटाबेस', email: 'ईमेल', software: 'सॉफ़्टवेयर', docker: 'Docker', metrics: 'मेट्रिक्स',
        security: 'सुरक्षा', ai: 'AI गेटवे', advanced: 'एडवांस्ड', users: 'यूज़र और बिलिंग', preferences: 'प्राथमिकताएँ',
        gatewayOnline: 'Edge Gateway चालू', gatewayOffline: 'Edge Gateway बंद',
        quickTitle: 'तुरंत सॉफ़्टवेयर इंस्टॉल', quickText: 'कुछ ही सेकंड में WordPress, रनटाइम या Docker स्टैक चलाएँ।', browse: 'ऐप टेम्पलेट देखें',
        cms: 'CMS', runtime: 'रनटाइम', templates: 'टेम्पलेट', database: 'डेटाबेस',
        aiText: 'मॉडल, चैट और MCP', new: 'नया', open: 'खोलें', running: 'चालू', copy: 'कॉपी', copied: 'कॉपी हुआ',
    },
    ar: {
        hosting: 'الاستضافة', platform: 'المنصة', admin: 'الإدارة',
        domains: 'النطاقات', files: 'الملفات', databases: 'قواعد البيانات', email: 'البريد', software: 'البرمجيات', docker: 'Docker', metrics: 'المقاييس',
        security: 'الأمان', ai: 'بوابة الذكاء الاصطناعي', advanced: 'متقدم', users: 'المستخدمون والفوترة', preferences: 'التفضيلات',
        gatewayOnline: 'Edge Gateway متصل', gatewayOffline: 'Edge Gateway متوقف',
        quickTitle: 'تثبيت سريع للبرامج', quickText: 'شغّل WordPress أو بيئات التشغيل أو حزم Docker خلال ثوانٍ.', browse: 'تصفح قوالب التطبيقات',
        cms: 'CMS', runtime: 'بيئة تشغيل', templates: 'قوالب', database: 'قاعدة بيانات',
        aiText: 'النماذج والدردشة وMCP', new: 'جديد', open: 'فتح', running: 'يعمل', copy: 'نسخ', copied: 'تم النسخ',
    },
    zh: {
        hosting: '托管', platform: '平台', admin: '管理',
        domains: '域名', files: '文件', databases: '数据库', email: '邮箱', software: '软件', docker: 'Docker', metrics: '指标',
        security: '安全', ai: 'AI 网关', advanced: '高级', users: '用户与计费', preferences: '偏好设置',
        gatewayOnline: 'Edge Gateway 在线', gatewayOffline: 'Edge Gateway 离线',
        quickTitle: '快速安装软件', quickText: '几秒内启动 WordPress、运行环境或 Docker 应用。', browse: '浏览应用模板',
        cms: 'CMS', runtime: '运行环境', templates: '模板', database: '数据库',
        aiText: '模型、聊天与 MCP', new: '新', open: '打开', running: '运行中', copy: '复制', copied: '已复制',
    },
};

export function useText() {
    const { locale } = useI18n();

    return (key) => TEXT[locale.value]?.[key] ?? TEXT.en[key] ?? key;
}
