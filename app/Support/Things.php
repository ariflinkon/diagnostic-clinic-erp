<?php

namespace App\Support;

use App\Models;

/**
 * The lists an organisation keeps itself. One description serves the form on the screen and the check on the server.
 * A field: [name, name in English, kind, rules, more]. Kinds: text, long, money, number, percent, date, time, bool, pick (more = choices), many (more = choices), of (more = another list), these (several of another list), hours, days, lines.
 */
final class Things
{
    public const ALL = [
        'tests' => ['টেস্ট', 'Tests', Models\Test::class, ['settings'], [
            'code' => ['ছোট কোড', 'Short code', 'text', 'required|string|max:20|regex:/^[a-z0-9-]+$/'],
            'name' => ['নাম (ইংরেজিতে, রিপোর্টে যাবে)', 'Name on the report', 'text', 'required|string|max:120'],
            'dept' => ['বিভাগ', 'Department', 'pick', 'required', 'depts'],
            'kind' => ['ধরন', 'Kind', 'pick', 'required|in:lab,imaging', ['lab' => 'ল্যাব', 'imaging' => 'ইমেজিং']],
            'specimen' => ['নমুনা', 'Specimen', 'pick', 'nullable|required_if:kind,lab', 'specimens'],
            'tube' => ['টিউব', 'Tube', 'pick', 'nullable', 'tubes'],
            'method' => ['পদ্ধতি', 'Method', 'text', 'nullable|string|max:120'],
            'minutes' => ['রিপোর্টে কত মিনিট', 'Minutes to report', 'number', 'required|integer|min:1|max:60000'],
            'run_days' => ['কোন দিন করা হয়', 'Days it is run', 'days', 'required|string|regex:/^[1-7]{1,7}$/'],
            'run_at' => ['একসঙ্গে (ব্যাচে) করলে কয়টায়', 'Hour of the batch, if it is run in one', 'time', 'nullable|date_format:H:i'],
            'prep' => ['রোগীর প্রস্তুতি', 'Preparation', 'long', 'nullable|string|max:500'],
            'consumables' => ['টিউব ও সুইয়ের খরচ', 'Cost of tube and needle', 'money', 'nullable|integer|min:0'],
            'reader_fee' => ['রিপোর্ট পড়ার ফি', 'Reading fee', 'money', 'nullable|integer|min:0'],
            'licence_category' => ['লাইসেন্সের ক্যাটাগরি', 'Licence category', 'text', 'nullable|string|max:40'],
            'secret' => ['বিশেষ পরীক্ষা (নাম লুকানো থাকবে)', 'Special test, name hidden', 'bool', 'boolean'],
            'double_entry' => ['দুজন আলাদা করে লিখবে', 'Two people write it', 'bool', 'boolean'],
            'active' => ['চালু', 'In use', 'bool', 'boolean'],
        ]],
        'panels' => ['প্যানেল ও প্যাকেজ', 'Panels', Models\Panel::class, ['settings'], [
            'code' => ['ছোট কোড', 'Short code', 'text', 'required|string|max:20|regex:/^[a-z0-9-]+$/'], 'name' => ['নাম', 'Name', 'text', 'required|string|max:120'],
            'test_ids' => ['কোন কোন টেস্ট', 'Tests', 'these', 'required|array|min:2', 'tests'], 'active' => ['চালু', 'In use', 'bool', 'boolean'],
        ]],
        'members' => ['কর্মী', 'Staff', Models\Member::class, ['staff'], [
            'name' => ['নাম', 'Name', 'text', 'required|string|max:120'], 'roles' => ['ভূমিকা', 'Roles', 'many', 'required|array|min:1', 'roles'], 'branch_id' => ['শাখা', 'Branch', 'of', 'nullable|integer', 'branches'],
            'departments' => ['বিভাগ (খালি মানে সব)', 'Departments, empty for all', 'many', 'nullable|array', 'depts'], 'discount_limit' => ['সর্বোচ্চ ছাড় %', 'Largest discount %', 'percent', 'nullable'],
            'title' => ['পদ', 'Title', 'text', 'nullable|string|max:120'], 'degrees' => ['ডিগ্রি', 'Degrees', 'text', 'nullable|string|max:200'], 'qualified' => ['অনুমোদনের যোগ্যতা যাচাই করা হয়েছে', 'Qualified to approve', 'bool', 'boolean'],
            'bmdc_no' => ['বিএমডিসি নম্বর', 'BMDC number', 'text', 'nullable|string|max:30'], 'bmdc_until' => ['বিএমডিসির মেয়াদ', 'BMDC valid until', 'date', 'nullable|date'], 'on_licence' => ['প্রতিষ্ঠানের লাইসেন্সে নাম আছে', 'Named on the licence', 'bool', 'boolean'],
            'sees_secret' => ['বিশেষ পরীক্ষার দায়িত্ব', 'Handles special tests', 'bool', 'boolean'], 'active' => ['কাজ করেন', 'Active', 'bool', 'boolean'],
        ]],
        'branches' => ['শাখা ও সংগ্রহ কেন্দ্র', 'Branches', Models\Branch::class, ['settings'], [
            'name' => ['নাম', 'Name', 'text', 'required|string|max:120'], 'address' => ['ঠিকানা', 'Address', 'text', 'nullable|string|max:250'], 'licence_address' => ['লাইসেন্সে লেখা ঠিকানা', 'Address on the licence', 'text', 'required|string|max:250'],
            'is_collection' => ['শুধু নমুনা সংগ্রহ কেন্দ্র', 'Collection only', 'bool', 'boolean'], 'active' => ['চালু', 'In use', 'bool', 'boolean'],
        ]],
        'machines' => ['যন্ত্র', 'Machines', Models\Machine::class, ['machine.manage', 'qc.manage'], [
            'name' => ['নাম', 'Name', 'text', 'required|string|max:120'], 'model' => ['মডেল', 'Model', 'text', 'nullable|string|max:120'], 'serial' => ['সিরিয়াল নম্বর', 'Serial number', 'text', 'nullable|string|max:60'], 'dept' => ['বিভাগ', 'Department', 'pick', 'required', 'depts'],
            'test_ids' => ['কোন কোন টেস্ট করে', 'Tests', 'these', 'nullable|array', 'tests'], 'map' => ['যন্ত্রের কোড = আমাদের ঘর', 'Code of the machine = our field', 'map', 'nullable|array'], 'calibrated_on' => ['শেষ calibration', 'Calibrated on', 'date', 'nullable|date'], 'calibrate_by' => ['পরের calibration', 'Calibrate by', 'date', 'nullable|date'], 'active' => ['চালু', 'In use', 'bool', 'boolean'],
        ]],
        'controls' => ['কন্ট্রোল (QC)', 'Controls', Models\Control::class, ['qc.manage'], [
            'machine_id' => ['যন্ত্র', 'Machine', 'of', 'required|integer', 'machines'], 'field_id' => ['ফলের ঘর', 'Field', 'of', 'required|integer', 'fields'], 'level' => ['লেভেল', 'Level', 'text', 'required|string|max:20'], 'lot' => ['লট', 'Lot', 'text', 'required|string|max:40'],
            'expires_on' => ['মেয়াদ', 'Expires', 'date', 'nullable|date'], 'mean' => ['Mean', 'Mean', 'decimal', 'required'], 'sd' => ['SD', 'SD', 'decimal', 'required'], 'source' => ['কোথা থেকে (কাগজের নাম)', 'Source', 'text', 'required|string|max:300'], 'active' => ['চালু', 'In use', 'bool', 'boolean'],
        ]],
        'outside_labs' => ['বাইরের ল্যাব', 'Outside laboratories', Models\OutsideLab::class, ['settings'], [
            'name' => ['নাম', 'Name', 'text', 'required|string|max:120'], 'phone' => ['ফোন', 'Phone', 'text', 'nullable|string|max:20'], 'rates' => ['কোন টেস্ট, কত দর, কত ঘণ্টায়', 'Tests, rates and hours', 'rates', 'nullable|array'], 'active' => ['চালু', 'In use', 'bool', 'boolean'],
        ]],
        'referrers' => ['কে পাঠান', 'Who sends patients', Models\Referrer::class, ['settings', 'bill.create'], [
            'name' => ['নাম', 'Name', 'text', 'required|string|max:120'], 'phone' => ['ফোন', 'Phone', 'text', 'nullable|string|max:20'], 'kind' => ['ধরন', 'Kind', 'pick', 'required|in:doctor,other', ['doctor' => 'ডাক্তার', 'other' => 'অন্য']], 'active' => ['চালু', 'In use', 'bool', 'boolean'],
        ]],
        'corporates' => ['কর্পোরেট', 'Companies', Models\Corporate::class, ['settings'], [
            'name' => ['নাম', 'Name', 'text', 'required|string|max:120'], 'contact' => ['যোগাযোগ', 'Contact', 'text', 'nullable|string|max:200'], 'credit_limit' => ['বাকির সীমা (০ মানে সীমা নেই)', 'Credit limit, 0 for none', 'money', 'nullable|integer|min:0'], 'valid_until' => ['চুক্তির শেষ', 'Contract until', 'date', 'nullable|date'], 'check_on' => ['চেকআপের দিন', 'Check-up day', 'date', 'nullable|date'], 'active' => ['চালু', 'In use', 'bool', 'boolean'],
        ]],
        'cards' => ['সদস্য কার্ড ও তহবিল', 'Member cards', Models\Card::class, ['staff'], [
            'kind' => ['ধরন', 'Kind', 'pick', 'required|in:family,poor', ['family' => 'পরিবার কার্ড', 'poor' => 'গরিব রোগীর তহবিল']], 'name' => ['নাম', 'Name', 'text', 'required|string|max:120'], 'phone' => ['ফোন', 'Phone', 'text', 'nullable|string|max:20'], 'percent' => ['ছাড় %', 'Discount %', 'percent', 'required'], 'until' => ['মেয়াদ', 'Until', 'date', 'required|date'], 'active' => ['চালু', 'In use', 'bool', 'boolean'],
        ]],
        'report_templates' => ['রিপোর্টের template', 'Report templates', Models\ReportTemplate::class, ['imaging.write', 'settings'], [
            'dept' => ['বিভাগ', 'Department', 'pick', 'required', 'depts'], 'test_id' => ['শুধু এই টেস্টে', 'Only this test', 'of', 'nullable|integer', 'tests'], 'name' => ['নাম', 'Name', 'text', 'required|string|max:120'], 'sections' => ['অংশ: শিরোনাম ও লেখা', 'Sections', 'sections', 'required|array|min:1'], 'phrases' => ['দ্রুত বাক্য', 'Quick sentences', 'lines', 'nullable|array'],
            'is_normal' => ['"স্বাভাবিক" template', 'A "normal" template', 'bool', 'boolean'], 'active' => ['চালু', 'In use', 'bool', 'boolean'],
        ]],
        'doctors' => ['ডাক্তারের সময় ও ফি', 'Doctors', Models\Doctor::class, ['staff', 'settings'], [
            'member_id' => ['ডাক্তার', 'Doctor', 'of', 'required|integer', 'members'], 'speciality' => ['বিষয়', 'Speciality', 'text', 'nullable|string|max:120'], 'fee_new' => ['নতুন রোগীর ফি', 'Fee, new', 'money', 'required|integer|min:0'], 'fee_old' => ['পুরোনো রোগীর ফি', 'Fee, old', 'money', 'required|integer|min:0'], 'fee_report' => ['রিপোর্ট দেখানোর ফি', 'Fee, showing a report', 'money', 'required|integer|min:0'],
            'old_days' => ['কত দিনের মধ্যে পুরোনো', 'Old within days', 'number', 'required|integer|min:0|max:3650'], 'centre_percent' => ['কেন্দ্রের ভাগ %', 'Share of the centre %', 'percent', 'required'], 'tax_percent' => ['উৎসে কর %', 'Tax at source %', 'percent', 'nullable'], 'minutes' => ['প্রতি রোগী কত মিনিট', 'Minutes each', 'number', 'required|integer|min:1|max:240'], 'daily_limit' => ['দিনে সর্বোচ্চ', 'Most in a day', 'number', 'required|integer|min:1|max:500'],
            'hours' => ['বসার সময়', 'Hours', 'hours', 'required|array'], 'away' => ['ছুটির দিন', 'Days off', 'dates', 'nullable|array'], 'online' => ['অনলাইনে সিরিয়াল', 'Online serials', 'bool', 'boolean'], 'active' => ['চালু', 'In use', 'bool', 'boolean'],
        ]],
        'beds' => ['বেড ও কেবিন', 'Beds', Models\Bed::class, ['settings'], [
            'branch_id' => ['শাখা', 'Branch', 'of', 'required|integer', 'branches'], 'ward' => ['ওয়ার্ড', 'Ward', 'text', 'required|string|max:80'], 'label' => ['বেড নম্বর', 'Bed', 'text', 'required|string|max:20'], 'kind' => ['ধরন', 'Kind', 'pick', 'required|in:bed,cabin', ['bed' => 'বেড', 'cabin' => 'কেবিন']], 'rate' => ['দিনের ভাড়া', 'Rate a day', 'money', 'required|integer|min:0'],
            'col' => ['নকশায় কলাম', 'Column on the plan', 'number', 'required|integer|min:1|max:12'], 'row' => ['নকশায় সারি', 'Row on the plan', 'number', 'required|integer|min:1|max:30'], 'active' => ['চালু', 'In use', 'bool', 'boolean'],
        ]],
        'packages' => ['অপারেশনের প্যাকেজ', 'Packages', Models\Package::class, ['settings'], [
            'name' => ['নাম', 'Name', 'text', 'required|string|max:120'], 'price' => ['দাম', 'Price', 'money', 'required|integer|min:0'], 'bed_days' => ['কত রাত থাকা ধরা আছে', 'Nights included', 'number', 'required|integer|min:0|max:365'], 'drugs' => ['ওষুধ ধরা আছে', 'Medicines included', 'bool', 'boolean'], 'operation' => ['অপারেশন ও তার জিনিস ধরা আছে', 'Operation and its supplies included', 'bool', 'boolean'],
            'includes' => ['কী আছে', 'Included', 'long', 'required|string|max:3000'], 'excludes' => ['কী নেই', 'Not included', 'long', 'required|string|max:3000'], 'active' => ['চালু', 'In use', 'bool', 'boolean'],
        ]],
        'items' => ['রিএজেন্ট, কিট ও ওষুধ', 'Reagents, kits, medicines', Models\Item::class, ['stock'], [
            'name' => ['নাম', 'Name', 'text', 'required|string|max:120'], 'kind' => ['ধরন', 'Kind', 'pick', 'required|in:reagent,supply,drug', ['reagent' => 'রিএজেন্ট বা কিট', 'supply' => 'টিউব, সুই, ফিল্ম', 'drug' => 'ওয়ার্ড ও OT-এর ওষুধ']], 'unit' => ['একক (যেমন test, pcs)', 'Unit', 'text', 'required|string|max:20'], 'temperature' => ['তাপমাত্রা', 'Temperature', 'text', 'nullable|string|max:40'],
            'open_days' => ['খোলার পরে কত দিন', 'Days after opening', 'number', 'nullable|integer|min:1|max:3650'], 'lead_days' => ['আসতে কত দিন লাগে', 'Days to arrive', 'number', 'required|integer|min:0|max:365'], 'sell' => ['বিক্রির দর (ওয়ার্ডে)', 'Charged on the ward', 'money', 'nullable|integer|min:0'], 'controlled' => ['নিয়ন্ত্রিত ওষুধ', 'Controlled medicine', 'bool', 'boolean'], 'active' => ['চালু', 'In use', 'bool', 'boolean'],
        ]],
        'test_items' => ['এক টেস্টে কী কত লাগে', 'Used by one test', Models\TestItem::class, ['stock', 'settings'], [
            'test_id' => ['টেস্ট', 'Test', 'of', 'required|integer', 'tests'], 'item_id' => ['জিনিস', 'Item', 'of', 'required|integer', 'items'], 'qty' => ['কত', 'How much', 'number', 'required|integer|min:1|max:10000'],
        ]],
        'suppliers' => ['সরবরাহকারী', 'Suppliers', Models\Supplier::class, ['stock'], ['name' => ['নাম', 'Name', 'text', 'required|string|max:120'], 'phone' => ['ফোন', 'Phone', 'text', 'nullable|string|max:20'], 'active' => ['চালু', 'In use', 'bool', 'boolean']]],
        'contracts' => ['যন্ত্রের চুক্তি', 'Machine contracts', Models\Contract::class, ['stock', 'books.write'], [
            'machine_id' => ['যন্ত্র', 'Machine', 'of', 'required|integer', 'machines'], 'kind' => ['ধরন', 'Kind', 'pick', 'required|in:rent,instalment,reagent', ['rent' => 'ভাড়া', 'instalment' => 'কিস্তি', 'reagent' => 'রিএজেন্ট কেনার শর্তে']], 'monthly' => ['মাসে কত', 'A month', 'money', 'required|integer|min:0'], 'min_tests' => ['মাসে কমপক্ষে কত টেস্ট', 'Fewest tests a month', 'number', 'nullable|integer|min:0'], 'profit_per_test' => ['টেস্টপ্রতি গড় লাভ', 'Profit a test', 'money', 'nullable|integer|min:0'],
            'starts_on' => ['শুরু', 'From', 'date', 'required|date'], 'ends_on' => ['শেষ', 'Until', 'date', 'nullable|date'], 'terms' => ['শর্ত', 'Terms', 'long', 'nullable|string|max:1000'],
        ]],
        'waste' => ['চিকিৎসা বর্জ্য', 'Medical waste', Models\Waste::class, ['stock', 'stock.use', 'licence'], [
            'day' => ['তারিখ', 'Day', 'date', 'required|date|before_or_equal:today'], 'kind' => ['ধরন', 'Kind', 'pick', 'required|in:infectious,sharp,chemical,plastic,general', ['infectious' => 'সংক্রামক', 'sharp' => 'ধারালো', 'chemical' => 'রাসায়নিক', 'plastic' => 'প্লাস্টিক', 'general' => 'সাধারণ']], 'grams' => ['ওজন (গ্রাম)', 'Grams', 'number', 'required|integer|min:1|max:10000000'], 'taken_by' => ['কে নিল', 'Taken by', 'text', 'required|string|max:120'], 'manifest' => ['চালান নম্বর', 'Manifest', 'text', 'nullable|string|max:60'],
        ]],
        'referral_rules' => ['রেফারেল ফির নিয়ম', 'Referral rules', Models\ReferralRule::class, ['referral.view'], [
            'referrer_id' => ['কার জন্য (খালি মানে সবাই)', 'For whom', 'of', 'nullable|integer', 'referrers'], 'test_id' => ['কোন টেস্ট', 'Test', 'of', 'nullable|integer', 'tests'], 'dept' => ['কোন বিভাগ', 'Department', 'pick', 'nullable', 'depts'], 'percent' => ['শতাংশ', 'Percent', 'percent', 'nullable'], 'amount' => ['বা নির্দিষ্ট টাকা', 'Or a fixed amount', 'money', 'nullable|integer|min:0'], 'active' => ['চালু', 'In use', 'bool', 'boolean'],
        ]],
        'partners' => ['অংশীদার', 'Partners', Models\Partner::class, ['books.write'], ['name' => ['নাম', 'Name', 'text', 'required|string|max:120'], 'share' => ['ভাগ %', 'Share %', 'percent', 'required'], 'active' => ['চালু', 'In use', 'bool', 'boolean']]],
        'jobs_of_staff' => ['বেতন ও শিফট', 'Pay and shifts', Models\StaffJob::class, ['staff'], ['member_id' => ['কর্মী', 'Person', 'of', 'required|integer', 'members'], 'salary' => ['মাসিক বেতন', 'Salary a month', 'money', 'required|integer|min:0'], 'shift_from' => ['শিফট শুরু', 'Shift from', 'time', 'required|date_format:H:i'], 'shift_to' => ['শিফট শেষ', 'Shift to', 'time', 'required|date_format:H:i']]],
        'licences' => ['লাইসেন্সের খাতা', 'Licences', Models\Licence::class, ['licence'], [
            'kind' => ['ধরন', 'Kind', 'pick', 'required|in:dghs,environment,radiation,narcotics,fire,trade', ['dghs' => 'স্বাস্থ্য অধিদপ্তর', 'environment' => 'পরিবেশ', 'radiation' => 'বিকিরণ', 'narcotics' => 'মাদক', 'fire' => 'ফায়ার', 'trade' => 'ট্রেড']], 'no' => ['নম্বর', 'Number', 'text', 'nullable|string|max:80'], 'address' => ['ঠিকানা', 'Address', 'text', 'nullable|string|max:250'], 'categories' => ['অনুমোদিত ক্যাটাগরি (প্রতি লাইনে একটি)', 'Allowed categories', 'lines', 'nullable|array'], 'starts_on' => ['শুরু', 'From', 'date', 'nullable|date'], 'ends_on' => ['মেয়াদ শেষ', 'Until', 'date', 'required|date'],
        ]],
        'incidents' => ['অভিযোগ ও ভুলের খাতা', 'Complaints and mistakes', Models\Incident::class, ['licence', 'audit', 'critical', 'bill.create'], [
            'kind' => ['ধরন', 'Kind', 'pick', 'required|in:report,needle,complaint,other', ['report' => 'ভুল রিপোর্ট', 'needle' => 'সুই ফোটা', 'complaint' => 'অভিযোগ', 'other' => 'অন্য']], 'at' => ['কখন', 'When', 'datetime', 'required|date|before_or_equal:now'], 'what' => ['কী হয়েছে', 'What happened', 'long', 'required|string|max:3000'], 'cause' => ['কারণ', 'Cause', 'long', 'nullable|string|max:3000'], 'changed' => ['কী বদলানো হলো', 'What was changed', 'long', 'nullable|string|max:3000'], 'state' => ['অবস্থা', 'State', 'pick', 'nullable|in:open,closed', ['open' => 'খোলা', 'closed' => 'শেষ']],
        ]],
        'corporate_people' => ['কর্পোরেটের কর্মী', 'People of companies', Models\CorporatePerson::class, ['settings'], ['corporate_id' => ['প্রতিষ্ঠান', 'Company', 'of', 'required|integer', 'corporates'], 'staff_no' => ['কর্মী নম্বর', 'Staff number', 'text', 'required|string|max:40'], 'name' => ['নাম', 'Name', 'text', 'required|string|max:120']]],
    ];

    public const ROLES = ['owner' => 'মালিক', 'manager' => 'শাখা ম্যানেজার', 'reception' => 'রিসেপশন', 'technologist' => 'টেকনোলজিস্ট', 'signer' => 'স্বাক্ষরকারী', 'radiographer' => 'রেডিওলজি টেকনোলজিস্ট', 'radiologist' => 'বাইরের radiologist', 'doctor' => 'ডাক্তার', 'nurse' => 'নার্স', 'accountant' => 'হিসাবরক্ষক', 'store' => 'স্টোর'];

    /** @return array<string, string> */
    public static function choices(mixed $more): array
    {
        return match ($more) {
            'depts' => Catalogue::DEPTS, 'specimens' => Catalogue::SPECIMENS, 'roles' => self::ROLES,
            'tubes' => array_map(fn ($t) => $t['name'] ?? $t[0], (Tenant::org()->setting('tubes') ?? []) + Catalogue::TUBES), default => (array) $more,
        };
    }
}
