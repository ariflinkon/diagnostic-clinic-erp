# অগ্রগতি

স্পেসিফিকেশন: [SPEC](SPEC.md)। কেন এমন করা হলো: [DECISIONS](DECISIONS.md)। যা আটকে আছে বা মানুষকে দেখতে হবে: [OPEN-ITEMS](OPEN-ITEMS.md)।

## কোথায় আছি

ধাপ ০ থেকে ৭ শেষ। ১১৫টি ফিচারের ১১৪টি স্ক্রিন থেকে ডেটাবেস পর্যন্ত চলে ও অন্তত একটি পরীক্ষা আছে। F022 (ছবি থেকে টেস্ট পড়া) বন্ধ, কারণ বাইরের সেবা ও আইনি মত লাগবে। আসল সার্ভার, আসল analyser ও আসল প্রিন্টারে কিছুই চালানো হয়নি; সব পরীক্ষা বানানো তথ্যে।

| কী | কোথায় |
| --- | --- |
| টুল | এই repo, branch `geckox/project-thread-fl8aa7` |
| প্যাকেজ, দাম, সুপার অ্যাডমিনের পাতা | GeckoX-License-Panel, PR 20 |
| ওয়েবসাইট, বিক্রির পেজ, এক অ্যাকাউন্টে প্রবেশ | GeckoX-Business-Hub, PR 50 |
| বসানো | [GO_LIVE](GO_LIVE.md) ও [guide](guide) |
| এক পাতার নির্দেশ, ছবিসহ | [guide/DESKS](guide/DESKS.md) |
| নমুনা কাগজ | [samples](samples) |

## এর পরের কাজ

1. [OPEN-ITEMS](OPEN-ITEMS.md)-এর "আগে যা দেখতে হবে" অংশ, সবার আগে স্বাস্থ্যতথ্য বিদেশের সার্ভারে রাখা যাবে কি না।
2. PR 20, তারপর PR 50 দেখা ও মেলানো; পরে [GO_LIVE](GO_LIVE.md) ধরে একটি পরীক্ষার সার্ভারে বসানো।
3. একটি আসল analyser, একটি লেবেল প্রিন্টার ও একটি রসিদ প্রিন্টারে চালিয়ে দেখা।
4. একজন প্যাথলজিস্টের হাতে দশটি বানানো রিপোর্ট দেখানো।

## ফিচার

"পরীক্ষা" ঘরে `tests/Feature` ও `tests/Unit`-এর ক্লাস এবং নামের শুরু। `e2e` মানে `tests/e2e/run.mjs`, আসল ব্রাউজারে। `*.test.ts` আছে `resources/js/lib`-এ।


### ক. প্রতিষ্ঠান ও সেটআপ

| | ফিচার | কোথায় | পরীক্ষা | অবস্থা |
| --- | --- | --- | --- | --- |
| F001 | প্রতিষ্ঠানের ধরন | Setup; Desks.php | PackageTest a_chamber_has_no_laboratory, SiteTest a_new_customer | ✓ |
| F002 | ৩০ মিনিটের সেটআপ | Setup | WorkTest the_centre_is_set_up, CornersTest the_set_up_puts_tests_in | ✓ |
| F003 | টেস্টের তালিকা | সেটিংস → টেস্ট ও মাত্রা | WorkTest the_centre_is_set_up, SiteTest a_test_added_for_everybody | ✓ মাত্রা খালি থাকে |
| F004 | স্বাভাবিক ও বিপজ্জনক মাত্রা | সেটিংস → টেস্ট ও মাত্রা | CalculationsTest 10, DeskTest ranges_are_proposed, ReportSafetyTest 10 ও 20 | ✓ |
| F005 | প্যানেল ও প্যাকেজ | সেটিংস → প্যানেল | MoneyTest a_test_inside_a_panel, bill.test.ts | ✓ |
| F006 | দামের তালিকা | সেটিংস → দাম | MoneyTest the_price_of_the_day | ✓ |
| F007 | শাখা ও সংগ্রহ কেন্দ্র | সেটিংস → শাখা; নমুনা → "অন্য শাখায় পাঠান" | PackageTest branches_are_counted, SafetyTest (state flow) | ✓ |
| F008 | প্যাড ও কাগজের মাপ | সেটিংস → প্যাড ও ছাপা | PaperTest 34, WorkTest the_centre_is_set_up | ✓ আসল প্যাডে ছেপে দেখা বাকি |
| F009 | পুরোনো তথ্য আনা | সেটিংস → Excel থেকে আনা | DeskTest old_patients_come_from_excel, CornersTest tests_and_prices_come | ✓ পুরোনো রিপোর্ট আনা যায় না (DECISIONS) |

### খ. রিসেপশন, রোগী ও বিল

| | ফিচার | কোথায় | পরীক্ষা | অবস্থা |
| --- | --- | --- | --- | --- |
| F010 | এক লাইনের বিল | রিসেপশন | e2e bill, bill.test.ts, DeskTest test_01 | ✓ |
| F011 | রোগী চেনা | রিসেপশন; রোগীর কার্ড | IsolationTest two_patients_are_joined, CornersTest joined_patients_part_again, WorkTest people_are_found | ✓ |
| F012 | বয়স ঠিকভাবে | রিসেপশন | CalculationsTest 10, bill.test.ts an_age | ✓ |
| F013 | বিল ও রসিদ | রিসেপশন | MoneyTest 01_02, a_discount_stays; PaperTest 34 | ✓ |
| F014 | প্রস্তুতির নির্দেশ | রসিদ; নমুনা | PaperTest 34, WorkTest the_laboratory_repeats | ✓ |
| F015 | রিপোর্টের সময় | রিসেপশন; রসিদ | MoneyTest the_promised_time_knows, bill.test.ts | ✓ |
| F016 | টোকেন ও লাইন | নমুনা; সিরিয়াল | WorkTest the_urgent_and_the_old | ✓ |
| F017 | টিভির স্ক্রিন | /tv/… | DeskTest 28, CornersTest the_television | ✓ ঘোষণার শব্দ মালিক তুলবেন |
| F018 | বাতিল ও ফেরত | রিসেপশন; আজ | MoneyTest 01_02, WorkTest a_cancelled_test_waits | ✓ |
| F019 | বাকি | ডেলিভারি | DeskTest money_owed_does_not_hold_back | ✓ |
| F020 | কর্পোরেট ও চুক্তি | রিসেপশন; সেটিংস → কর্পোরেট; হিসাব | WorkTest companies_and_the_papers, DoctorTest tissue_numbers | ✓ |
| F021 | সদস্য কার্ড ও ছাড় | সেটিংস → সদস্য কার্ড ও তহবিল; রিসেপশন | DoctorTest tissue_numbers, WorkTest people_are_found | ✓ |
| F022 | ব্যবস্থাপত্রের ছবি থেকে টেস্ট | অ্যাডমিনে "সেট করা হয়নি" | — | **বন্ধ:** adapter আছে, সেবা বাছা হয়নি। মালিকের পাতায় কিছু দেখায় না |

### গ. নমুনা

| | ফিচার | কোথায় | পরীক্ষা | অবস্থা |
| --- | --- | --- | --- | --- |
| F023 | বারকোড লেবেল | নমুনা; লেবেলের PDF | MoneyTest barcodes_have_a_check_digit, PaperTest 34 | ✓ আসল লেবেল প্রিন্টারে দেখা বাকি |
| F024 | নমুনা নেওয়া | নমুনা → নেওয়া বাকি | ReportSafetyTest 16, WorkTest the_laboratory_repeats | ✓ |
| F025 | নমুনার পথ | সব ডেস্কে পথ; নমুনা → ল্যাবের পথে | SafetyTest only_the_written_changes, OverviewTest the_day_of_the_owner | ✓ |
| F026 | ল্যাবে গ্রহণ | নমুনা (স্ক্যান); ল্যাব → র‍্যাক | ReportSafetyTest 16 | ✓ |
| F027 | নমুনা বাতিল | নমুনা | ReportSafetyTest a_bad_sample | ✓ |
| F028 | নমুনা ছাড়া রিপোর্ট নয় | যাচাই ও সই | ReportSafetyTest 16 | ✓ |
| F029 | বাইরের ল্যাবে পাঠানো | ল্যাব; সেটিংস → বাইরের ল্যাব | WorkTest the_laboratory_repeats_sends_out | ✓ |
| F030 | নমুনা রাখা ও ফেলা | নমুনা → ফ্রিজে | WorkTest the_laboratory_repeats_sends_out | ✓ |
| F031 | বাড়ি থেকে নমুনা | নমুনা → বাড়ি থেকে (ফোনেও) | DoctorTest tissue_numbers, CornersTest a_sample_at_home | ✓ ডিফল্ট বন্ধ |

### ঘ. ল্যাব ও ফল

| | ফিচার | কোথায় | পরীক্ষা | অবস্থা |
| --- | --- | --- | --- | --- |
| F032 | টিউব র‍্যাক ও কাজের তালিকা | ল্যাব | e2e desks, WorkTest the_laboratory_repeats | ✓ |
| F033 | ফল লেখা | ল্যাব | CalculationsTest results_keep_their_digits | ✓ |
| F034 | গণনা করা ফল | ল্যাব; রিপোর্ট | CalculationsTest 04–07, SafetyTest a_formula, ReportSafetyTest formulas_on_a_bill | ✓ |
| F035 | মাত্রা ও চিহ্ন | ল্যাব; রিপোর্ট | CalculationsTest 08, flags; ReportSafetyTest 20 | ✓ |
| F036 | আগের ফলের সঙ্গে মেলানো | ল্যাব | ReportSafetyTest 17 | ✓ |
| F037 | বিপজ্জনক ফল | সব ডেস্কের ওপরে; যাচাই ও সই → বিপজ্জনক ফল | ReportSafetyTest 18, WorkTest controls_calibration | ✓ |
| F038 | আবার পরীক্ষা | ল্যাব; যাচাই ও সই | WorkTest the_laboratory_repeats | ✓ |
| F039 | মান নিয়ন্ত্রণ (QC) | মান → কন্ট্রোল | CalculationsTest 11, ReportSafetyTest 19 | ✓ |
| F040 | যন্ত্র ও calibration | মান → যন্ত্র | WorkTest controls_calibration | ✓ |
| F041 | যন্ত্র থেকে সরাসরি ফল | মান → যন্ত্র; ল্যাব; Windows সংযোগকারী | SafetyTest astm, hl7; CsvTest; ReportSafetyTest 25; DeskTest the_connector; CornersTest a_result_of_a_machine; connector_test.go | ✓ আসল analyser-এ দেখা বাকি |
| F042 | কালচার ও সংবেদনশীলতা | ল্যাব | DoctorTest an_interim_culture | ✓ |
| F043 | হিস্টো ও সাইটোপ্যাথলজি | ল্যাব | DoctorTest tissue_numbers | ✓ |
| F044 | রক্তের গ্রুপ | ল্যাব | ReportSafetyTest 24 | ✓ |

### ঙ. ইমেজিং

| | ফিচার | কোথায় | পরীক্ষা | অবস্থা |
| --- | --- | --- | --- | --- |
| F045 | রুমের তালিকা | ইমেজিং | WorkTest a_room_of_pictures | ✓ |
| F046 | রিপোর্টের template | ইমেজিং; সেটিংস | DoctorTest imaging_asks, a_normal_template | ✓ |
| F047 | গর্ভের শিশুর লিঙ্গ নয় | ইমেজিং; অনুমোদন | SafetyTest 23, DoctorTest a_normal_template | ✓ |
| F048 | গর্ভাবস্থার হিসাব | ইমেজিং | CalculationsTest 09, DoctorTest imaging_asks | ✓ |
| F049 | ছবি | ইমেজিং | WorkTest a_room_of_pictures | ✓ PACS: লিংকের ঠিকানা সেটিংসে বসে; আসল PACS-এ দেখা বাকি |
| F050 | ফিল্ম ও ডোজ | ইমেজিং | WorkTest a_room_of_pictures, DoctorTest imaging_asks | ✓ |
| F051 | দূর থেকে রিপোর্ট | ইমেজিং | DoctorTest a_reader_from_outside | ✓ |

### চ. রিপোর্ট, স্বাক্ষর ও ডেলিভারি

| | ফিচার | কোথায় | পরীক্ষা | অবস্থা |
| --- | --- | --- | --- | --- |
| F052 | তিন ধাপ | ল্যাব; যাচাই ও সই | ReportSafetyTest 21, WorkTest the_signer_reviews | ✓ |
| F053 | স্বাক্ষরের নিয়ম | সেটিংস; সুপার অ্যাডমিন → নিয়ম | ReportSafetyTest 21, SiteTest a_dated_rule | ✓ ইলেকট্রনিক সই অ্যাডমিন খোলা পর্যন্ত বন্ধ |
| F054 | স্বাক্ষরকারীর কাগজ | সেটিংস → কর্মী; খাতা | ReportSafetyTest 21, OfficeTest the_papers_of_the_law | ✓ |
| F055 | সই করা কপি তোলা | যাচাই ও সই → স্ক্যান | DeskTest the_signed_paper_finds | ✓ আসল স্ক্যানারের ফাইলে দেখা বাকি |
| F056 | ডেলিভারি ডেস্ক | ডেলিভারি | DeskTest money_owed, ReportSafetyTest 22 | ✓ |
| F057 | রোগীর লিংক | /r/… | DeskTest 27, a_report_that_is_only_approved; e2e phone | ✓ |
| F058 | গোপন টেস্ট | সব জায়গায় "বিশেষ পরীক্ষা" | DeskTest 26, 27, 28 | ✓ |
| F059 | আসল রিপোর্ট যাচাই | /v/… | ReportSafetyTest 22 | ✓ |
| F060 | সংশোধিত রিপোর্ট | যাচাই ও সই | ReportSafetyTest 22, CornersTest a_new_link_closes | ✓ |
| F061 | আগের ফলের রেখা | ডাক্তার; ল্যাব; রিপোর্ট | DoctorTest a_doctor_sees, PaperTest 33 | ✓ |
| F062 | সব এক ফাইলে | ডেলিভারি | PaperTest 34, WorkTest the_signer_reviews | ✓ |

### ছ. ডাক্তার ও চেম্বার

| | ফিচার | কোথায় | পরীক্ষা | অবস্থা |
| --- | --- | --- | --- | --- |
| F063 | ডাক্তারের সময় ও সিরিয়াল | সিরিয়াল; /s/… | DoctorTest days_off, the_page_for_serials | ✓ |
| F064 | ফি | সিরিয়াল | DoctorTest a_fee_follows | ✓ |
| F065 | রোগী দেখা | ডাক্তার (ফোনেও) | DoctorTest a_doctor_sees, WorkTest the_desk_of_a_doctor | ✓ |
| F066 | ব্যবস্থাপত্র | ডাক্তার | DoctorTest a_doctor_sees, PaperTest 34 | ✓ |
| F067 | অ্যালার্জি ও পুরোনো রোগ | সব ডেস্ক; ডাক্তার | DoctorTest a_doctor_sees | ✓ |
| F068 | টেস্ট লেখা | ডাক্তার → রিসেপশন | WorkTest the_desk_of_a_doctor | ✓ |
| F069 | ফলোআপ | সিরিয়াল | WorkTest the_desk_of_a_doctor | ✓ |
| F070 | ডাক্তারের পাওনা | হিসাব; ডাক্তার | CalculationsTest 14, DoctorTest a_fee_follows | ✓ |

### জ. ছোট ক্লিনিক

| | ফিচার | কোথায় | পরীক্ষা | অবস্থা |
| --- | --- | --- | --- | --- |
| F071 | ভর্তি | ওয়ার্ড | WardTest a_stay_from_the_door, admission_over_the_web | ✓ সম্মতিপত্রের ভাষা আইনজীবী দেখবেন |
| F072 | বেডের নকশা | ওয়ার্ড → বেডের নকশা | WardTest a_stay_from_the_door | ✓ |
| F073 | নার্সের খাতা | ওয়ার্ড | WardTest a_nurse_gives_only | ✓ |
| F074 | অপারেশন | ওয়ার্ড → আজকের OT | WardTest no_time_for_an_operation, WorkTest an_operation_over_http | ✓ |
| F075 | প্রসব ও নবজাতক | ওয়ার্ড | WardTest a_mother_and_her_baby | ✓ |
| F076 | চলমান বিল | ওয়ার্ড → টাকা | WardTest a_stay_from_the_door | ✓ |
| F077 | প্যাকেজ | সেটিংস → প্যাকেজ; ওয়ার্ড | WardTest a_package_covers | ✓ |
| F078 | ছাড়পত্র | ওয়ার্ড | WardTest nobody_leaves_without | ✓ |
| F079 | ওয়ার্ড ও OT-এর ওষুধ | ওয়ার্ড; মজুদ | WardTest a_controlled_medicine, a_delivery_file | ✓ |

### ঝ. রিএজেন্ট, মজুদ ও মিল

| | ফিচার | কোথায় | পরীক্ষা | অবস্থা |
| --- | --- | --- | --- | --- |
| F080 | রিএজেন্ট ও কিট | মজুদ → তাক | OfficeTest the_lot_that_ends_first | ✓ |
| F081 | টেস্টপ্রতি খরচ | মজুদ → জিনিস ও মাপ | OfficeTest the_lot_that_ends_first, a_result_is_never_kept_back | ✓ |
| F082 | টেস্ট ও রিএজেন্টের মিল | মজুদ → মিলিয়ে দেখা | CalculationsTest 12, OfficeTest the_count_is_compared | ✓ |
| F083 | কত দিন চলবে | মজুদ → তাক | WorkTest the_store_buys | ✓ |
| F084 | কেনা ও সরবরাহকারী | মজুদ → কেনা ও দর | WorkTest the_store_buys | ✓ |
| F085 | যন্ত্রের চুক্তি | মজুদ → যন্ত্রের চুক্তি | WorkTest the_store_buys | ✓ |
| F086 | চিকিৎসা বর্জ্য | মজুদ → বর্জ্য | WorkTest the_store_buys, OfficeTest the_papers_of_the_law | ✓ |

### ঞ. রেফারেল

| | ফিচার | কোথায় | পরীক্ষা | অবস্থা |
| --- | --- | --- | --- | --- |
| F087 | রোগী কোথা থেকে এলেন | রিসেপশন; হিসাব → কে পাঠান | OfficeTest 29 | ✓ |
| F088 | রেফারেল ফি | সেটিংস; সুপার অ্যাডমিন | OfficeTest 29 | ✓ ডিফল্ট বন্ধ |
| F089 | লুকানো হিসাব নয় | হিসাব → লাভ-ক্ষতি | OfficeTest 29 | ✓ |
| F090 | রোগীকে ছাড় | রিসেপশন | OfficeTest the_fee_can_go_to_the_patient, CornersTest what_a_sender_would_get | ✓ |

### ট. টাকা ও হিসাব

| | ফিচার | কোথায় | পরীক্ষা | অবস্থা |
| --- | --- | --- | --- | --- |
| F091 | কাউন্টার ও শিফট বন্ধ | রিসেপশন; হিসাব | WorkTest a_shift_is_counted_first | ✓ |
| F092 | টেস্টপ্রতি আসল লাভ | হিসাব → টেস্টপ্রতি লাভ | CalculationsTest 13, OfficeTest the_profit_of_a_test | ✓ |
| F093 | খরচ | হিসাব → খরচ | WorkTest the_money_of_the_office | ✓ |
| F094 | সন্দেহের তালিকা | হিসাব → যা জিজ্ঞেস করার | OfficeTest the_office_is_closed, WorkTest the_money_of_the_office | ✓ |
| F095 | পূর্ণ হিসাব | হিসাব → হিসাবের বই | OfficeTest the_books_balance, a_locked_month; MoneyTest the_books_are_only_added_to, the_sums_by_day | ✓ |
| F096 | অংশীদার | হিসাব → অংশীদার | WorkTest the_money_of_the_office | ✓ |
| F097 | কর্মী | হিসাব → হাজিরা ও বেতন | WorkTest the_money_of_the_office, CornersTest the_owner_looks_at_time | ✓ |

### ঠ. লাইসেন্স, গোপনীয়তা ও নিয়ম

| | ফিচার | কোথায় | পরীক্ষা | অবস্থা |
| --- | --- | --- | --- | --- |
| F098 | লাইসেন্সের খাতা | খাতা → লাইসেন্স ও মেয়াদ | WorkTest companies_and_the_papers, OfficeTest the_papers_of_the_law | ✓ |
| F099 | ক্যাটাগরির বাইরের টেস্ট | সেটিংস → টেস্ট | DeskTest things_keep_their_limits | ✓ |
| F100 | পরিদর্শনের ফাইল | খাতা → পরিদর্শনের ফাইল | OfficeTest the_papers_of_the_law | ✓ |
| F101 | ফির তালিকা | সেটিংস → টিভি ও দামের পাতা; /fees/… | CornersTest the_television_the_prices | ✓ |
| F102 | সংক্রামক রোগের তালিকা | খাতা → রোগের দৈনিক তালিকা | OfficeTest the_papers_of_the_law, CornersTest diseases_and_reports | ✓ সরকারি আসল ছক পাওয়া যায়নি |
| F103 | সম্মতি ও রোগীর অধিকার | খাতা → রোগীর অনুরোধ | OfficeTest a_patient_may_ask | ✓ |
| F104 | কে কার রিপোর্ট দেখেছে | খাতা → কে কী দেখেছেন | OfficeTest opening_the_report_of_an_acquaintance | ✓ |
| F105 | তথ্য কোথায় রাখা | খাতা → তথ্য কোথায় থাকে | SiteTest a_backup_comes_back | ✓ দেশের ভেতরের দ্বিতীয় জায়গা বসানো বাকি |
| F106 | অভিযোগ ও ভুলের খাতা | খাতা → অভিযোগ ও ভুল | OfficeTest the_papers_of_the_law | ✓ |

### ড. মালিক, রিপোর্ট ও সহায়তা

| | ফিচার | কোথায় | পরীক্ষা | অবস্থা |
| --- | --- | --- | --- | --- |
| F107 | মালিকের পাতা | আজ (ফোনেও) | OverviewTest the_day_of_the_owner; e2e phone | ✓ |
| F108 | রিপোর্টের সময় | আজ → রিপোর্টের সময় | CalculationsTest 15, OverviewTest time_quality_and_income | ✓ |
| F109 | মানের সূচক | আজ → মান | OverviewTest time_quality_and_income | ✓ |
| F110 | আয় ও রোগী | আজ → আয় ও রোগী | OverviewTest, CornersTest the_owner_looks_at_time | ✓ |
| F111 | নিজের তথ্য নামানো | খাতা → সব তথ্য নামান | OfficeTest everything_can_be_taken_away, CornersTest diseases_and_reports | ✓ |
| F112 | ইন্টারনেট না থাকলে | রিসেপশন, নমুনা, ল্যাব | e2e offline, offline.test.ts, DeskTest a_bill_made_without_internet | ✓ |
| F113 | শেখার অংশ | /learn; অনুশীলনের বিল | LearnTest | ✓ |
| F114 | ডেমো প্রতিষ্ঠান | /demo/… | SecurityTest the_doors_of_the_demonstration; e2e | ✓ আসল সার্ভারে বন্ধ; আলাদা বসানো ডেমোতে খোলা |
| F115 | সাহায্য | ? চাপলে | LearnTest help_has_the_number, cover.test.ts | ✓ সাপোর্টের নম্বর অ্যাডমিনে বসাতে হবে |

## বাধ্যতামূলক ৩৫টি পরীক্ষা (SPEC §১৪)

সব পাস।

| পরীক্ষা | কোথায় |
| --- | --- |
| 1–3 বিল, বাতিল, ছাড়ের ভাগ | CalculationsTest 01–03, MoneyTest 01_02, DeskTest 01, bill.test.ts |
| 4–9 LDL, MCV, calcium, eGFR, একক, গর্ভকাল | CalculationsTest 04–09 |
| 10 নমুনার দিনের বয়স | CalculationsTest 10, ReportSafetyTest 10 |
| 11 Westgard | CalculationsTest 11 |
| 12–15 রিএজেন্ট, লাভ, ডাক্তার, সময় | CalculationsTest 12–15 |
| 16–18 নমুনা, হঠাৎ পার্থক্য, বিপজ্জনক ফল | ReportSafetyTest 16–18 |
| 19–22 QC, মাত্রা নেই, সই, সংশোধন | ReportSafetyTest 19–22 |
| 23 গর্ভের শিশুর লিঙ্গ | SafetyTest 23, DoctorTest a_normal_template |
| 24–25 রক্তের গ্রুপ, যন্ত্রের বার্তা | ReportSafetyTest 24–25 |
| 26 আলাদা প্রতিষ্ঠান, রিসেপশন, গোপন টেস্ট | IsolationTest 26, DeskTest 26 |
| 27–28 রোগীর লিংক, বার্তা | DeskTest 27–28, SiteTest a_closed_channel |
| 29 রেফারেল বন্ধের তারিখ | OfficeTest 29 |
| 30 দুই কাউন্টার, ২০০ বিল | CounterRaceTest 30 |
| 31 ইন্টারনেট ছাড়া ৪০ বিল | e2e offline |
| 32 মেয়াদ শেষ | DeskTest 32 |
| 33 কীবোর্ড, মাপ, contrast, সাদাকালো | e2e bill, sizes, contrast; PaperTest 33 |
| 34 বাংলা কাগজ, ১৫ টেস্ট | PaperTest 34 |
| 35 backup ফেরানো | SiteTest a_backup_comes_back |

## শেষবার যা মাপা হয়েছে

২৪ ডিসেম্বর ২০২৬: PHP-র ১৮২টি পরীক্ষা (২,০১১টি যাচাই) পাস।

**Live:** ২৪ ডিসেম্বর ২০২৬ থেকে geckox.net/diagnostic-এ চলছে; মালিকের কথায় বিক্রি খোলা হয়েছে ২৫ ডিসেম্বর; খোলা ডেমো geckox.net/diagnostic-demo-তে। সেখানে `clinic:check` ও `deploy/check.sh` ঠিক, Hub-এর সঙ্গে কথা চলে, cron ও backup চলে। একই সার্ভারে আলাদা database-এ ছয় দিনের বানানো কাজ (১৮৯ বিল) করিয়ে backup নিয়ে ফেরানো হয়েছে: ১০,৮২৩ সারি, সব দাগ মিলেছে। ২৫ ডিসেম্বর ওয়েবসাইট ও টুল একসঙ্গে চালিয়ে লগইন, প্রথম প্রশ্ন, সাত ধাপের সেটআপ ও প্রথম বিল পর্যন্ত দেখা হয়েছে (পরীক্ষার সার্ভারে)।

গতি: [SPEED](SPEED.md)।
