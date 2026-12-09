# Backup ও ফেরত আনা

## কী backup হয়
প্রতি রাতে একটা zip ফাইল তৈরি হয় `storage/app/backups/borno-bilash/` ফোল্ডারে। এতে থাকে:
- পুরো database (`db-dumps/mysql-ecommerce.sql`)
- আসল ছবি ও ফাইল (`originals/`) আর public ফাইল (`public/`)

Code থাকে git-এ, তাই সেটা backup-এ নেই। ছোট WebP ছবিগুলো আসল ছবি থেকে আবার বানানো যায়।

## সময়সূচি
এটা চলতে হলে `php artisan schedule:work` চালু থাকতে হবে (server-এ cron দিয়ে `php artisan schedule:run` প্রতি মিনিটে)।

| সময় | কাজ |
|---|---|
| রাত ১:০০ | পুরনো backup মোছা (৭ দিনের সব, তারপর ১৬ দিন দৈনিক একটা, ৮ সপ্তাহ সাপ্তাহিক একটা …) |
| রাত ১:৩০ | নতুন backup |
| রাত ৩:০০ | backup ঠিক আছে কিনা পরীক্ষা; সমস্যা হলে `BACKUP_NOTIFY_EMAIL`-এ ইমেইল |
| সাপ্তাহিক | এক বছরের পুরনো activity log মোছা |

হাতে চালাতে: `php artisan backup:run`। তালিকা দেখতে: `php artisan backup:list`।

## জরুরি
- **Backup কম্পিউটারের বাইরেও রাখুন** (external drive বা cloud)। একই disk-এ থাকা backup disk নষ্ট হলে কাজে আসে না।
- `.env`-এ `BACKUP_ARCHIVE_PASSWORD` দিলে zip-এ password থাকবে। Password হারালে backup খোলা যাবে না, তাই নিরাপদ জায়গায় লিখে রাখুন।

## ফেরত আনা (restore)
1. zip খুলুন।
2. Database: `E:/xampp/mysql/bin/mysql -h127.0.0.1 -P3307 -uroot ecommerce < db-dumps/mysql-ecommerce.sql`
3. ফাইল: `originals/` আর `public/` ফোল্ডার `storage/app/`-এর ভেতরে কপি করুন।
4. `php artisan storage:link` (না থাকলে) এবং `php artisan queue:work` চালু রাখুন; ছোট ছবি না থাকলে `php artisan media-library:regenerate`; ভিডিওর কপি না থাকলে `php artisan artworks:process-videos --all`।
