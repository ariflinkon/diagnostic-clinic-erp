# অন্য সার্ভারে সরানো

দেশের ভেতরের কোনো সার্ভারে, বা যেকোনো নতুন জায়গায়। কোড একই থাকে, বদলায় শুধু `.env`।

## যা লাগবে

- PHP 8.3 বা নতুন, MariaDB 10.6 বা নতুন, Apache (বা nginx), HTTPS সনদ, cron।
- পুরোনো সার্ভারের `.env` থেকে `APP_KEY`, `PATIENT_KEY`, `PATIENT_KEY_OLD` আর `BACKUP_KEY`। **নতুন key বানালে পুরোনো কোনো রোগী আর পড়া যাবে না।**

## ধাপ

1. **নতুন জায়গায় বসান।** [চালু করা](../GO_LIVE.md)-র ৩ নম্বর ধাপ। ফোল্ডার অন্য হলে:
   ```
   WEB=/var/www/html/diagnostic PHP=/usr/bin/php sh deploy/install.sh
   ```
   `public_html`-এর ভেতরের `index.php` সফটওয়্যার খোঁজে দুই ফোল্ডার ওপরে `diagnostic-app` নামে। অন্য জায়গায় রাখলে ওয়েব সার্ভারে `DIAGNOSTIC_APP=/পথ` বসান (Apache-তে `SetEnv`)।
2. নতুন `.env`-এ ওপরের চারটি পুরোনো key বসান, `php artisan config:cache`।
3. **পুরোনো সার্ভার থামান,** যেন এর পরে কেউ কিছু না লেখেন: `php artisan down`। কাউন্টারগুলো ইন্টারনেট না থাকার মতো বিল জমা রাখবে।
4. পুরোনো সার্ভারে `php artisan clinic:backup`। তৈরি ফাইলটি আর পুরো `storage/app/private` ফোল্ডার নতুন সার্ভারের একই জায়গায় নিন (`rsync` বা `scp`)।
5. নতুন সার্ভারে:
   ```
   php artisan clinic:restore backups/diagnostic-তারিখ.bak
   php artisan clinic:check
   ```
   ফেরানো শেষে সব হিসাবের দাগ আর সব রিপোর্ট নিজের ছাপের সঙ্গে মেলানো হয়। **"DO NOT WORK WITH THIS DATABASE" এলে থামুন,** পুরোনোটি `php artisan up` করে আবার চালু করুন।
6. cron বসান। `CLINIC_LOCATION` বদলান।
7. ঠিকানা বদলালে: `.env`-এ `APP_URL` ও `SESSION_PATH`, আর geckox.net-এর `.env`-এ `DIAGNOSTIC_URL`। **রোগীদের হাতে থাকা রিপোর্টের লিংক পুরোনো ঠিকানার,** তাই ঠিকানা একই রেখে DNS বদলানোই ভালো। না পারলে পুরোনো ঠিকানা থেকে নতুনটিতে 301 বসান।
8. `sh deploy/check.sh https://নতুন-ঠিকানা`, তারপর একটি পুরোনো রিপোর্ট খুলে আর ছেপে দেখুন।
9. যন্ত্রের Windows সংযোগকারীর ঠিকানা বদলালে সেটি আবার যুক্ত করুন ([সংযোগকারী](CONNECTOR.md))।

পুরোনো সার্ভারের তথ্য অন্তত দুই সপ্তাহ রাখুন, তারপর মুছুন: database, `storage/app/private`, `.env`, আর hosting-এর নিজের backup।

## ফাইল আলাদা জায়গায় রাখা

ছবি ও স্ক্যান S3-এর মতো কোনো জায়গায় রাখতে `.env`-এ `CLINIC_DISK=s3` আর `AWS_*` মান বসান, তারপর `storage/app/private`-এর ফাইল সেখানে তুলুন। ফাইল আগে থেকেই encrypted, তবু জায়গাটি private রাখুন। দেশের ভেতরে backup-এর দ্বিতীয় কপির জন্য `CLINIC_COPY_DISK`।

## nginx

`public_html/diagnostic`-এর `.htaccess` nginx পড়ে না। সমান নিয়ম:

```
location /diagnostic/ {
    location ~ /\. { deny all; }
    try_files $uri /diagnostic/index.php?$query_string;
    location ~ \.php$ { include fastcgi_params; fastcgi_param SCRIPT_FILENAME $document_root/diagnostic/index.php; fastcgi_param SCRIPT_NAME /diagnostic/index.php; fastcgi_pass unix:/run/php/php8.3-fpm.sock; }
}
```

Apache-তে এই বসানো পরীক্ষা করা হয়েছে, nginx-এ হয়নি।
