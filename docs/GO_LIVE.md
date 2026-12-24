# চালু করা (deploy)

ক্রমটি বদলাবেন না। শেষ ধাপের আগে কাস্টমার কিছুই দেখবেন না, আর প্রতিটি ধাপ থেকে ফেরা যায়। কমান্ডগুলো Hostinger-এর SSH ধরে লেখা; অন্য সার্ভারের জন্য [অন্য সার্ভারে সরানো](guide/MOVE.md)।

## আগে যা ঠিক থাকতে হবে

- [x] License Panel-এর PR 20 আর GeckoX-Business-Hub-এর PR 50 merge করা হয়েছে (২৪ ডিসেম্বর ২০২৬)। ধাপ ১ থেকে ৫ ওই দিনই করা।
- [ ] [OPEN-ITEMS](OPEN-ITEMS.md)-এর "আগে যা দেখতে হবে" অংশ দেখা হয়েছে। সবচেয়ে বড়টি: **রোগীর তথ্য বিদেশের সার্ভারে রাখা যাবে কি না, আইনজীবীর লিখিত মত।** মত না এলে দেশের ভেতরের সার্ভার নিন, কোড বদলাতে হবে না।
- [x] প্যাকেজের দাম ঠিক হয়েছে।
- [ ] সার্ভারে PHP 8.3 বা নতুন (extension: curl, dom, fileinfo, gd, mbstring, openssl, pdo_mysql, zip) আর MariaDB 10.6 বা নতুন।

## ১. License Panel

Database-এর backup নিন (Admin, Backup), কোড বসান, তারপর Admin, Database updates থেকে `2026_12_24_021` চালান। একটি পণ্য আর তার প্যাকেজ যোগ হয়।
**দেখুন:** Admin, Plans-এ নতুন প্যাকেজগুলো আছে, পুরোনোগুলো আগের মতো।
**ফেরা:** আগের কোড। নতুন সারি থাকলেও ক্ষতি নেই।

## ২. geckox.net

Database-এর backup নিন, কোড বসান, তারপর:

```
composer install --no-dev -o && php artisan migrate --force && php artisan optimize
```

পণ্যটি বন্ধ অবস্থায় যোগ হয়, দাম ছাড়া।
**দেখুন:** সাইট, লগইন আর পুরোনো টুলগুলো আগের মতো চলে। `geckox.net/diagnostic-clinic-software` 404 দেয়।
**ফেরা:** আগের কোড।

## ৩. এই সফটওয়্যার

hPanel, Databases থেকে নতুন database আর তার নিজের user বানান। তারপর:

```
cd ~/domains/geckox.net
git clone https://github.com/ariflinkon/diagnostic-clinic-erp.git diagnostic-app && cd diagnostic-app
CLINIC_DB=নাম CLINIC_DB_USER=ইউজার CLINIC_DB_PASS='পাসওয়ার্ড' /opt/alt/php84/usr/bin/php deploy/configure.php https://geckox.net/diagnostic
sh deploy/install.sh
```

`configure.php` নতুন key-সহ `.env` লেখে। `install.sh` কোড, টেবিল আর `public_html/diagnostic` বসায়; ওই ফোল্ডার অন্য কিছুর হলে কিছুই করে না। শেষে লেখে সার্ভারে কী ঠিক আছে, কী বাকি।

**এখনই করুন:** `.env`-এর `PATIENT_KEY`, `BACKUP_KEY` আর `APP_KEY` সার্ভারের বাইরে নিরাপদ জায়গায় লিখে রাখুন, দুই জায়গায় হলে ভালো। এগুলো হারালে কোনো backup কাজে আসবে না, আমরাও ফেরাতে পারব না।

**ফেরা:** `public_html/diagnostic` মুছুন। বাকি সাইট এটির কথা জানে না।

## ৪. দুই দিকের গোপন চাবি

```
openssl rand -hex 32
```

একই মান দিন এখানে `HUB_SECRET`-এ, আর geckox.net-এর `.env`-এ `DIAGNOSTIC_TOOL_SECRET`-এ। দুই ফোল্ডারেই `php artisan config:cache` চালান। এটি ছাড়া কেউ লগইন করতে পারবে না।

এখানে `CLINIC_LOCATION`-ও লিখুন, যেমন `"Singapore"` বা `"Bangladesh"`: মালিক দেখতে পান তাঁর তথ্য কোন দেশে।

## ৫. Cron

hPanel, Advanced, Cron jobs, প্রতি মিনিটে:

```
* * * * * /opt/alt/php84/usr/bin/php ~/domains/geckox.net/diagnostic-app/artisan schedule:run
```

রাত ১২:০৫-এ বেডের ভাড়া, ২:৩০-এ backup, আর প্রতি মিনিটে না-জানানো বিপজ্জনক ফলের খবর এখান থেকে চলে।

## ৬. পরীক্ষা

```
/opt/alt/php84/usr/bin/php artisan clinic:backup
/opt/alt/php84/usr/bin/php artisan clinic:check
sh deploy/check.sh https://geckox.net/diagnostic
```

`clinic:check`-এ কোনো `WRONG` থাকা চলবে না, `check.sh`-এর শেষে `All as expected.` আসবে। তারপর অ্যাডমিন হিসেবে:

1. Admin, Catalog, Diagnostic & Clinic খুলুন: দাম, নিয়ম আর Branding ভরুন ([অ্যাডমিন গাইড](guide/ADMIN.md))।
2. নিজের একটি অ্যাকাউন্টে "পরীক্ষা" নামে প্রতিষ্ঠান খুলে একটি বানানো রোগীর বিল, নমুনা, ফল, সই ও ডেলিভারি করুন। আসল রোগীর তথ্য দেবেন না।
3. একটি backup খালি database-এ ফিরিয়ে দেখুন ([backup গাইড](guide/BACKUP.md))।

## ৭. খোলা ডেমো

পণ্যের পাতার "নমুনা খুলুন" বোতাম যায় `geckox.net/diagnostic-demo/demo`-তে। এটি একই কোডের আরেকটি বসানো, নিজের database ও key নিয়ে; আসল সেন্টারের তথ্যের সঙ্গে এর কোনো যোগ নেই। আরেকটি খালি database বানিয়ে:

```
cd ~/domains/geckox.net
git clone https://github.com/ariflinkon/diagnostic-clinic-erp.git diagnostic-demo-app && cd diagnostic-demo-app
CLINIC_DB=নাম CLINIC_DB_USER=ইউজার CLINIC_DB_PASS='পাসওয়ার্ড' /opt/alt/php84/usr/bin/php deploy/configure.php https://geckox.net/diagnostic-demo
```

`.env`-এ `CLINIC_DEMO_LOGIN=true` দিন, `HUB_SECRET` খালি রাখুন। তারপর:

```
WEB=~/domains/geckox.net/public_html/diagnostic-demo sh deploy/install.sh
/opt/alt/php84/usr/bin/php artisan clinic:demo
```

ধাপ ৫-এর মতো একটি cron দিন, `diagnostic-demo-app` ফোল্ডার ধরে। ডেমো দিনে তিনবার (৯:১০, ১:১০, ৬:১০) সব মুছে নতুন হয়। `clinic:demo` আসল সেন্টার বা `HUB_SECRET` পেলে কিছুই করে না।
**ফেরা:** `public_html/diagnostic-demo` মুছুন।

## ৮. চালু

Admin, Catalog, Products: Active। পণ্যের পাতা আর Products মেনুতে সঙ্গে সঙ্গে দেখাবে।
**ফেরা:** বন্ধ করুন। যাঁরা কিনেছেন তাঁদের কাজ চলতে থাকবে।

## পরে নতুন সংস্করণ

```
cd ~/domains/geckox.net/diagnostic-app && git pull && sh deploy/install.sh && sh deploy/check.sh https://geckox.net/diagnostic
```

খোলা ডেমোতেও একই কাজ, `WEB=~/domains/geckox.net/public_html/diagnostic-demo` দিয়ে।

`install.sh` টেবিল বদলানোর আগে নিজেই একটি backup নেয়। বসানোর সময় (সাধারণত এক মিনিটের কম) কাউন্টার ইন্টারনেট না থাকার মতো চলে, বিল জমা থাকে।

**ফেরা:** `git checkout <আগের commit> && sh deploy/install.sh`। টেবিলে নতুন কিছু যোগ হয়ে থাকলে পুরোনো কোড সাধারণত তাতেও চলে; না চললে বসানোর আগের backup ফেরান।

## প্রথম সপ্তাহ

প্রতিদিন দেখুন: `storage/logs` (রোগীর তথ্য এতে থাকে না), `php artisan clinic:check`, আর `storage/app/private`-এর মাপ।
