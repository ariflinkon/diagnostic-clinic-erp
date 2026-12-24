<?php

// What a form answers when something is missing. Names of fields come from the form itself, or from the list below.
$sizes = fn (string $array, string $file, string $numeric, string $string) => compact('array', 'file', 'numeric', 'string');

return [
    'accepted' => ':attribute মানতে হবে।',
    'after' => ':attribute :date-এর পরে হবে।',
    'after_or_equal' => ':attribute :date বা তার পরে হবে।',
    'array' => ':attribute ঠিকভাবে আসেনি।',
    'before' => ':attribute :date-এর আগে হবে।',
    'before_or_equal' => ':attribute :date বা তার আগে হবে।',
    'boolean' => ':attribute হ্যাঁ বা না হবে।',
    'date' => ':attribute একটি তারিখ হবে।',
    'date_format' => ':attribute-এর তারিখ বা সময় ঠিকভাবে লেখা হয়নি।',
    'digits' => ':attribute ঠিক :digits সংখ্যার হবে।',
    'email' => ':attribute একটি ই-মেইল ঠিকানা হবে।',
    'exists' => ':attribute তালিকায় নেই। আবার বাছুন।',
    'file' => ':attribute একটি ফাইল হবে।',
    'gte' => $sizes(':attribute কমপক্ষে :valueটি হবে।', ':attribute কমপক্ষে :value KB হবে।', ':attribute কমপক্ষে :value হবে।', ':attribute কমপক্ষে :value অক্ষরের হবে।'),
    'in' => ':attribute তালিকা থেকে বাছুন।',
    'integer' => ':attribute পূর্ণ সংখ্যা হবে।',
    'max' => $sizes(':attribute :maxটির বেশি হতে পারে না।', ':attribute :max KB-র বেশি হতে পারে না।', ':attribute :max-এর বেশি হতে পারে না।', ':attribute :max অক্ষরের বেশি হতে পারে না।'),
    'mimes' => ':attribute এই ধরনের ফাইল হবে: :values।',
    'min' => $sizes(':attribute কমপক্ষে :minটি হবে।', ':attribute কমপক্ষে :min KB হবে।', ':attribute কমপক্ষে :min হবে।', ':attribute কমপক্ষে :min অক্ষরের হবে।'),
    'numeric' => ':attribute সংখ্যা হবে।',
    'regex' => ':attribute ঠিকভাবে লেখা হয়নি।',
    'required' => ':attribute দিন।',
    'required_if' => ':attribute দিন।',
    'required_with' => ':attribute দিন।',
    'required_without' => ':attribute দিন।',
    'size' => $sizes(':attribute ঠিক :sizeটি হবে।', ':attribute ঠিক :size KB হবে।', ':attribute ঠিক :size হবে।', ':attribute ঠিক :size অক্ষরের হবে।'),
    'string' => ':attribute লেখা হবে।',
    'uploaded' => ':attribute আসেনি। ফাইলটি ছোট করে আবার দিন।',
    'url' => ':attribute একটি ওয়েব ঠিকানা হবে।',
    'uuid' => 'ফর্মটি আবার খুলে চেষ্টা করুন।',

    'attributes' => [
        'name' => 'নাম', 'patient.name' => 'রোগীর নাম', 'patient' => 'রোগী', 'patient_id' => 'রোগী', 'phone' => 'ফোন নম্বর', 'patient.phone' => 'ফোন নম্বর', 'age' => 'বয়স', 'patient.age' => 'বয়স', 'sex' => 'লিঙ্গ', 'patient.sex' => 'লিঙ্গ', 'address' => 'ঠিকানা',
        'reason' => 'কারণ', 'why' => 'কারণ', 'note' => 'নোট', 'amount' => 'টাকার অঙ্ক', 'method' => 'কীভাবে টাকা', 'ref' => 'লেনদেনের নম্বর', 'day' => 'তারিখ', 'from' => 'শুরুর তারিখ', 'to' => 'শেষের তারিখ', 'month' => 'মাস', 'at' => 'সময়', 'date' => 'তারিখ', 'items' => 'টেস্ট', 'values' => 'ফল',
        'lines' => 'তালিকা', 'lines.*.lot' => 'লট নম্বর', 'lines.*.qty' => 'পরিমাণ', 'lines.*.cost' => 'দাম', 'lines.*.item_id' => 'জিনিস', 'lines.*.expires_on' => 'মেয়াদ', 'qty' => 'পরিমাণ', 'counted' => 'গোনা সংখ্যা', 'float' => 'ড্রয়ারের টাকা', 'file' => 'ফাইল', 'pin' => 'PIN', 'code' => 'কোড',
        'kind' => 'ধরন', 'doctor_id' => 'ডাক্তার', 'bed_id' => 'বেড', 'guardian' => 'অভিভাবকের নাম', 'guardian_phone' => 'অভিভাবকের ফোন', 'supplier_id' => 'সরবরাহকারী', 'invoice' => 'চালান নম্বর', 'account' => 'খরচের খাত', 'shelf' => 'কোন তাকে', 'source' => 'উৎস', 'from_days' => 'শুরুর বয়স', 'to_days' => 'শেষের বয়স',
        'diagnosis' => 'রোগ নির্ণয়', 'treatment' => 'চিকিৎসা', 'starts_at' => 'শুরুর সময়', 'minutes' => 'কত মিনিট', 'surgeon_id' => 'সার্জন', 'assistant_id' => 'সহকারী', 'anaesthetist_id' => 'অজ্ঞানের ডাক্তার', 'born_at' => 'জন্মের সময়', 'grams' => 'ওজন', 'text' => 'লেখা', 'next_on' => 'পরের তারিখ',
        'org.name' => 'প্রতিষ্ঠানের নাম', 'org.phone' => 'প্রতিষ্ঠানের ফোন', 'org.address' => 'প্রতিষ্ঠানের ঠিকানা', 'branch_id' => 'শাখা', 'doctor' => 'ডাক্তার', 'follow_up' => 'পরের তারিখ', 'unit' => 'একক', 'salary' => 'বেতন', 'consent' => 'সম্মতি',
    ],
];
