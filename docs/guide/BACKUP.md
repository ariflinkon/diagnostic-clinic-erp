# Backup আর ফেরানো

## কী হয় নিজে নিজে

প্রতি রাত ২:৩০-এ পুরো database-এর একটি encrypted ফাইল হয়: `storage/app/private/backups/diagnostic-তারিখ-সময়.bak`। ১৪ দিনের পুরোনোগুলো মুছে যায়। সুপার অ্যাডমিনের Overview পাতায় শেষ backup-এর সময় ও মাপ থাকে; ২৬ ঘণ্টার বেশি পুরোনো হলে সেখানে সতর্কতা আসে। `php artisan clinic:check`-ও বলে।

`.env`-এ `CLINIC_COPY_DISK` বসালে একই ফাইল আর রোগীর কাগজের ছবিগুলো দ্বিতীয় জায়গায়ও যায়। **এটি বসান।** একই সার্ভারের backup সার্ভার নষ্ট হলে কাজে আসে না।

## দুটি key

| Key | কী খোলে |
| --- | --- |
| `BACKUP_KEY` | backup-এর ফাইল |
| `PATIENT_KEY` | ভেতরের রোগীর নাম, ফোন, ফল ও ছবি |

ফাইল চুরি হলেও key ছাড়া পড়া যায় না। key হারালে আমরাও পড়তে পারব না। তাই দুটিই সার্ভারের বাইরে রাখুন, backup-এর পাশে নয়।

## হাতে নেওয়া

```
php artisan clinic:backup
```

## ফেরানো

**সবসময় খালি database-এ।** চলতি database-এর ওপর ফেরাতে গেলে সফটওয়্যার নিজেই মানা করে।

1. নতুন খালি database বানান, `.env`-এ তার নাম বসান, `php artisan config:cache`।
2. `php artisan migrate --force`
3. `php artisan clinic:restore backups/diagnostic-20261224-023000.bak` (দ্বিতীয় জায়গা থেকে হলে `--disk=নাম`)
4. শেষে এই লেখা আসতে হবে: `Every entry of the books and every report matches its hash.`
5. রোগীর কাগজের ছবি আলাদা ফাইল: `storage/app/private`-এ না থাকলে দ্বিতীয় জায়গা থেকে আনুন।
6. `php artisan up`। কাউন্টারে জমা থাকা বিল নিজে আসবে। backup-এর পরে যা লেখা হয়েছিল তা নেই: সেই সময়ের কাগজের রসিদ মিলিয়ে আবার লিখুন।

ফাইলে একটি অক্ষরও বদলালে ফেরানো থেমে যায়।

## মাসে একবার মহড়া

```
mysql -e "create database trial"
DB_DATABASE=trial php artisan migrate --force
DB_DATABASE=trial php artisan clinic:restore backups/সবচেয়ে-নতুন.bak
```

`php artisan config:cache` চালানো থাকলে `DB_DATABASE=` কাজ করে না; আগে `php artisan config:clear`, পরে আবার `config:cache`। শেষে database-টি মুছুন।

**২৪ ডিসেম্বর ২০২৬-এর মহড়া** (বানানো তথ্য, ডেভেলপারের কম্পিউটার): তিন প্রতিষ্ঠানের এক বছরের তথ্য, ৪,০০,৯৮৪ সারি। নিতে ৬ সেকেন্ড, ফাইল ৩৮ MB, ফেরাতে ২২ সেকেন্ড। বিল, ফল, রোগী ও হিসাবের যোগফল হুবহু মিলেছে। একটি বাইট বদলানো ফাইল ফেরানো যায়নি। আসল সার্ভারে (Hostinger) আলাদা database-এ ছোট মহড়াও হয়েছে: ১০,৮২৩ সারি, ফেরাতে ১ সেকেন্ড, সব মিলেছে।
