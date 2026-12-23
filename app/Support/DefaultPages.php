<?php

namespace App\Support;

/**
 * First drafts of the site's pages (step 6.1), written from how the site really works. They are a starting
 * point: a lawyer should check Terms, Privacy and the Return policy before launch. They follow the Digital
 * Commerce Operation Guidelines 2021 (delivery in 5 days in the same city and 10 days elsewhere; refunds in 10
 * days by the same payment method), the Consumer Rights Protection Act 2009, the Copyright Act 2023 and the
 * Personal Data Protection Ordinance 2025, as reported; the lawyer should confirm. Words in {braces} are
 * filled in from the settings when the page is shown, so the numbers always match the site.
 */
class DefaultPages
{
    /** @return array<string, array{title: string, title_bn: string, footer: string, sort: int, published: bool, body: string, body_bn: string}> */
    public static function all(): array
    {
        return [
            'terms' => [
                'title' => 'Terms of service', 'title_bn' => 'ব্যবহারের শর্ত', 'footer' => 'legal', 'sort' => 1, 'published' => true,
                'body' => <<<'MD'
These terms apply to everyone who uses {site}. By using the site or placing an order, you agree to them.

## 1. What we are
{site} is a marketplace. Artists list and sell their own work; we check artists and artworks, take payment, hold it safely, arrange delivery and pay the artist after delivery. The contract of sale for an artwork is between you and the artist.

## 2. Accounts
- Give true details and keep your password private. You are responsible for what is done with your account.
- One person, one account. We may close accounts used for fraud, abuse or breaking these terms.

## 3. Buying
- Prices are in Bangladeshi Taka and include the artwork; delivery is shown before you pay.
- An order is placed when you confirm it. You can pay online (card, bKash, Nagad or bank), by bKash or Nagad Send Money to our number, or by cash on delivery up to {cod_max}. Online payments are taken by SSLCommerz on its secure page. Our team checks Send Money payments.
- For online payment, we hold the artwork for you for 45 minutes. If the payment has not arrived by then, the order is cancelled. If money arrives after that, we return all of it. Our team may check a payment before the order goes ahead, for safety.
- An artwork is held for you once ordered. If the artist cannot send it, the order is cancelled and any payment is returned.
- **Delivery time:** within 5 days of confirmation inside the same city, and within 10 days elsewhere in Bangladesh. A piece made for you on request takes the time agreed with the artist. If we miss the deadline you may cancel and get all your money back.

## 4. What you own
Buying an artwork gives you the physical piece. **The copyright stays with the artist.** You may not copy, print, sell copies of, or use the image for business without the artist's written permission. Bangladesh's Copyright Act, 2023 applies.

## 5. Returns and refunds
See our [Return and refund policy](/p/returns). Money we owe you is returned within 10 days, to the same bKash, Nagad or card you paid with, at no cost to you.

## 6. Rules for everyone
- Deal and pay only through {site}. Do not share phone numbers or ask to pay outside the site.
- Do not list or report work dishonestly. Copied work is removed, and anyone can report it from the artwork page.
- Reviews must be honest and about a real purchase.

## 7. Our responsibility
We do our best to check artists and artworks, but descriptions and photos come from the artist. Our liability for any order is limited to the amount you paid for it, except where the law says otherwise.

## 8. Complaints
Write to us from the [Contact page](/p/contact). We reply within 2 working days and try to settle every complaint within 10 days. If you are not satisfied, you can also complain to the Directorate of National Consumer Rights Protection (ভোক্তা-অধিকার সংরক্ষণ অধিদপ্তর).

## 9. Changes
We may update these terms. The date of the latest change is shown on this page. Using the site after a change means you accept it.

## 10. Law
These terms are governed by the laws of Bangladesh, including the Consumer Rights Protection Act 2009 and the Digital Commerce Operation Guidelines 2021.
MD,
                'body_bn' => <<<'MD'
{site} ব্যবহারকারী সবার জন্য এই শর্তগুলো প্রযোজ্য। সাইট ব্যবহার করলে বা অর্ডার দিলে আপনি এগুলোতে রাজি হচ্ছেন।

## ১. আমরা কী
{site} একটা বাজার। শিল্পীরা নিজেদের কাজ এখানে রাখেন ও বিক্রি করেন; আমরা শিল্পী আর শিল্পকর্ম যাচাই করি, টাকা নিই ও নিরাপদে রাখি, delivery-র ব্যবস্থা করি, আর পৌঁছানোর পর শিল্পীকে টাকা দিই। শিল্পকর্ম বিক্রির চুক্তি আপনার আর শিল্পীর মধ্যে।

## ২. Account
- সঠিক তথ্য দিন আর পাসওয়ার্ড গোপন রাখুন। আপনার account দিয়ে যা হয় তার দায় আপনার।
- একজন মানুষ, একটা account। প্রতারণা, অপব্যবহার বা এই শর্ত ভাঙলে আমরা account বন্ধ করতে পারি।

## ৩. কেনা
- দাম টাকায়, শিল্পকর্মসহ; delivery চার্জ টাকা দেওয়ার আগে দেখানো হয়।
- আপনি নিশ্চিত করলে অর্ডার হয়। টাকা দিতে পারেন অনলাইনে (card, bKash, Nagad বা bank), আমাদের নম্বরে bKash বা Nagad-এ Send Money করে, অথবা {cod_max} পর্যন্ত ক্যাশ অন ডেলিভারিতে। অনলাইনে টাকা নেয় SSLCommerz, তাদের নিরাপদ পাতায়। Send Money করলে আমাদের দল মিলিয়ে দেখে।
- অনলাইনে টাকা দেওয়ার জন্য শিল্পকর্ম ৪৫ মিনিট আপনার জন্য রাখা হয়। এর মধ্যে টাকা না এলে অর্ডার বাতিল হয়। বাতিলের পর টাকা এলে পুরোটা ফেরত দিই। নিরাপত্তার জন্য কোনো payment আমাদের দল আগে যাচাই করতে পারে।
- অর্ডার হলে শিল্পকর্মটা আপনার জন্য রাখা হয়। শিল্পী পাঠাতে না পারলে অর্ডার বাতিল হয় আর টাকা ফেরত দেওয়া হয়।
- **Delivery-র সময়:** অর্ডার নিশ্চিত হওয়ার পর একই শহরে ৫ দিনের মধ্যে, আর বাংলাদেশের অন্য জায়গায় ১০ দিনের মধ্যে। অনুরোধে বানানো শিল্পকর্মে শিল্পীর সাথে ঠিক করা সময় লাগে। সময়ের মধ্যে না পৌঁছালে আপনি অর্ডার বাতিল করে পুরো টাকা ফেরত নিতে পারেন।

## ৪. আপনি কীসের মালিক
শিল্পকর্ম কিনলে আপনি বস্তুটার মালিক হন। **কপিরাইট শিল্পীরই থাকে।** শিল্পীর লিখিত অনুমতি ছাড়া ছবিটা কপি, প্রিন্ট, কপি বিক্রি বা ব্যবসায় ব্যবহার করা যাবে না। বাংলাদেশের কপিরাইট আইন, ২০২৩ প্রযোজ্য।

## ৫. ফেরত ও টাকা ফেরত
আমাদের [ফেরত ও টাকা ফেরতের নিয়ম](/p/returns) দেখুন। আপনার পাওনা টাকা ১০ দিনের মধ্যে যে bKash, Nagad বা card দিয়ে দিয়েছিলেন সেখানেই ফেরত দেওয়া হয়, আপনার কোনো খরচ ছাড়া।

## ৬. সবার জন্য নিয়ম
- লেনদেন আর টাকা শুধু {site}-এর মাধ্যমে। ফোন নম্বর দেবেন না, সাইটের বাইরে টাকা চাইবেন না।
- অসৎভাবে কাজ রাখবেন না বা রিপোর্ট করবেন না। কপি করা কাজ সরিয়ে দেওয়া হয়।
- Review সৎ হতে হবে, আর সত্যিকারের কেনা জিনিস নিয়ে।

## ৭. আমাদের দায়
আমরা শিল্পী আর শিল্পকর্ম যাচাইয়ের সর্বোচ্চ চেষ্টা করি, তবে বিবরণ আর ছবি শিল্পীর দেওয়া। আইনে অন্য কিছু না বললে, কোনো অর্ডারে আমাদের দায় সেই অর্ডারে আপনার দেওয়া টাকা পর্যন্ত।

## ৮. অভিযোগ
[যোগাযোগ পাতা](/p/contact) থেকে আমাদের লিখুন। আমরা ২ কর্মদিবসের মধ্যে উত্তর দিই আর ১০ দিনের মধ্যে প্রতিটা অভিযোগের সমাধানের চেষ্টা করি। সন্তুষ্ট না হলে আপনি জাতীয় ভোক্তা-অধিকার সংরক্ষণ অধিদপ্তরেও অভিযোগ করতে পারেন।

## ৯. পরিবর্তন
আমরা এই শর্ত বদলাতে পারি। শেষ পরিবর্তনের তারিখ এই পাতায় দেখানো থাকে। পরিবর্তনের পর সাইট ব্যবহার করলে আপনি তা মেনে নিচ্ছেন।

## ১০. আইন
এই শর্ত বাংলাদেশের আইন অনুযায়ী চলবে, যার মধ্যে আছে ভোক্তা-অধিকার সংরক্ষণ আইন ২০০৯ আর ডিজিটাল কমার্স পরিচালনা নির্দেশিকা ২০২১।
MD,
            ],
            'privacy' => [
                'title' => 'Privacy policy', 'title_bn' => 'গোপনীয়তার নীতি', 'footer' => 'legal', 'sort' => 2, 'published' => true,
                'body' => <<<'MD'
We collect only what we need to run {site}, and we never sell your details.

## What we keep
- **Account:** name, email, mobile number, password (stored only as a one-way hash).
- **Orders:** delivery address and phone, what you bought, payment method and transaction ID.
- **Online payments:** the transaction number, amount, type of card or wallet, bank name and SSLCommerz's risk mark. We never see or keep your card number, CVV or PIN.
- **Artists:** NID and payout account details, stored encrypted; seen only by the team members who check them.
- **Messages, offers, reviews and requests** you send on the site.
- **Security records:** sign-ins and important actions, with the device's IP address, kept to protect accounts.

## Who sees it
- **The artist** of your order sees the name, address and phone needed to send your parcel, and nothing else.
- **Couriers** get the delivery details for your parcel.
- If you pay online, **SSLCommerz** gets your name, email, phone, address, order number and the amount. You enter card or wallet details directly on its page, where its own privacy policy applies.
- **Our team** sees what their role needs. Every change to money or accounts is logged.
- Phone numbers, emails and links typed into messages, reviews and requests are hidden from the other side.

## Cookies
We use only the cookies needed to keep you signed in, remember your cart and language, and protect forms. No advertising trackers.

## How long
We keep order and payment records as the law requires for accounts. You can ask us to close your account; we then remove what we are not required to keep.

## Your rights
Under Bangladesh's Personal Data Protection Ordinance 2025 you can:
- see the data we hold about you, and get a copy;
- have it corrected;
- ask us to delete it, except what the law requires us to keep;
- take back a consent you gave, such as emails about new work from artists you follow.

Many of these you can do yourself on your profile. For the rest, write to us from the [Contact page](/p/contact); we answer within 30 days.

## Keeping it safe
Payment and identity details are encrypted, staff see only what their work needs, and the team signs in with a second step. If a breach ever puts your data at risk, we will tell you and the authorities as the law requires.
MD,
                'body_bn' => <<<'MD'
{site} চালাতে যা দরকার শুধু তা-ই আমরা রাখি, আর আপনার তথ্য কখনো বিক্রি করি না।

## কী রাখি
- **Account:** নাম, email, মোবাইল নম্বর, পাসওয়ার্ড (শুধু এমনভাবে, যা থেকে আসল পাসওয়ার্ড বের করা যায় না)।
- **অর্ডার:** delivery-র ঠিকানা ও ফোন, কী কিনেছেন, টাকা দেওয়ার মাধ্যম আর transaction ID।
- **অনলাইন payment:** transaction নম্বর, টাকার পরিমাণ, card বা wallet-এর ধরন, bank-এর নাম আর SSLCommerz-এর ঝুঁকির চিহ্ন। আপনার card নম্বর, CVV বা PIN আমরা দেখি না, রাখিও না।
- **শিল্পী:** NID আর টাকা পাঠানোর account, encrypted অবস্থায়; শুধু যাচাইয়ের দায়িত্বে থাকা দলের সদস্যরা দেখেন।
- সাইটে পাঠানো **বার্তা, প্রস্তাব, review আর অনুরোধ**।
- **নিরাপত্তার রেকর্ড:** login আর গুরুত্বপূর্ণ কাজ, যন্ত্রের IP ঠিকানাসহ, account রক্ষার জন্য।

## কে দেখে
- আপনার অর্ডারের **শিল্পী** পার্সেল পাঠাতে যতটুকু দরকার শুধু ততটুকু দেখেন: নাম, ঠিকানা আর ফোন।
- **Courier** আপনার পার্সেলের delivery-র তথ্য পায়।
- অনলাইনে টাকা দিলে **SSLCommerz** আপনার নাম, email, ফোন, ঠিকানা, অর্ডার নম্বর আর টাকার পরিমাণ পায়। Card বা wallet-এর তথ্য আপনি সরাসরি তাদের পাতায় দেন, সেখানে তাদের নিজের গোপনীয়তার নীতি চলে।
- **আমাদের দল** তাদের দায়িত্বে যা দরকার তা দেখে। টাকা বা account-এর প্রতিটা পরিবর্তন log-এ থাকে।
- বার্তা, review আর অনুরোধে লেখা ফোন নম্বর, email আর link অন্য পক্ষের কাছে লুকানো থাকে।

## Cookie
শুধু login রাখা, cart আর ভাষা মনে রাখা আর ফর্ম সুরক্ষার cookie ব্যবহার করি। বিজ্ঞাপনের কোনো tracker নেই।

## কত দিন
হিসাবের জন্য আইন যত দিন বলে, অর্ডার আর টাকার রেকর্ড তত দিন রাখি। আপনি account বন্ধ করতে বলতে পারেন; তখন যা রাখা বাধ্যতামূলক নয় তা মুছে দিই।

## আপনার অধিকার
বাংলাদেশের ব্যক্তিগত উপাত্ত সুরক্ষা অধ্যাদেশ ২০২৫ অনুযায়ী আপনি পারেন:
- আপনার সম্পর্কে আমাদের কাছে থাকা তথ্য দেখতে আর তার কপি নিতে;
- তা সংশোধন করাতে;
- তা মুছে ফেলতে বলতে, তবে আইন যা রাখতে বলে তা ছাড়া;
- দেওয়া সম্মতি ফিরিয়ে নিতে, যেমন follow করা শিল্পীর নতুন কাজের email।

এর অনেকগুলো profile থেকে নিজেই করতে পারেন। বাকিগুলোর জন্য [যোগাযোগ পাতা](/p/contact) থেকে লিখুন; আমরা ৩০ দিনের মধ্যে উত্তর দিই।

## নিরাপত্তা
টাকা আর পরিচয়ের তথ্য encrypted থাকে, দলের সদস্যরা কাজের জন্য যতটুকু দরকার শুধু ততটুকু দেখেন, আর দল দুই ধাপে login করে। কখনো তথ্য ফাঁস হয়ে আপনার ক্ষতির ঝুঁকি হলে আইন অনুযায়ী আপনাকে আর কর্তৃপক্ষকে জানাব।
MD,
            ],
            'returns' => [
                'title' => 'Return and refund policy', 'title_bn' => 'ফেরত ও টাকা ফেরতের নিয়ম', 'footer' => 'legal', 'sort' => 3, 'published' => true,
                'body' => <<<'MD'
## Before it is sent
You can cancel an order until the artist sends it. If you already paid, the full amount comes back to the number you paid from within 10 days.

## If it is late or never arrives
If the parcel doesn't reach you within 5 days in the same city or 10 days elsewhere, you may cancel and get all your money back within 10 days.

## After delivery
You can ask to return an artwork within **{return_days} days** of delivery if it:
- arrived damaged, or
- is clearly not what the listing described.

Ask from your order page, with photos of the problem. Please keep the packing.

## What happens next
1. Our team looks at your request, usually within 2 working days.
2. If we agree, we tell you whether the artwork has to come back. If it does, our team arranges it with you and we pay the courier.
3. Once it is back (or if no return is needed), we send the refund to your bKash or Nagad number within 10 days and give you the transaction ID. We don't charge you for sending the money. If you paid online, it goes back to the same card, wallet or bank account.

## How much you get back
For a return after delivery:
- **Refunded:** what you paid for the artwork (after any coupon discount), plus gift wrap and insurance if you paid for them.
- **Not refunded:** the delivery charge and the packing charge.
- If you return one artwork from an order, only that artwork's money comes back.

Example: artwork ৳7,500, coupon discount ৳750, delivery ৳130. You paid ৳6,880 and get back ৳6,750.

If the order is cancelled before it is sent, or you cancel because it didn't arrive in time, you get everything back, including the delivery charge.

## Not returnable
- A change of mind, when the artwork is as described.
- Damage after delivery.
- Custom pieces made for you, unless damaged or not as agreed.

The artist is paid only after the return window ends, so your money is safe while you decide.
MD,
                'body_bn' => <<<'MD'
## পাঠানোর আগে
শিল্পী পাঠানোর আগ পর্যন্ত অর্ডার বাতিল করতে পারেন। আগে টাকা দিয়ে থাকলে যে নম্বর থেকে দিয়েছিলেন, সেখানে ১০ দিনের মধ্যে পুরো টাকা ফেরত আসে।

## দেরি হলে বা না পৌঁছালে
একই শহরে ৫ দিনের মধ্যে বা অন্য জায়গায় ১০ দিনের মধ্যে পার্সেল না পৌঁছালে আপনি অর্ডার বাতিল করে ১০ দিনের মধ্যে পুরো টাকা ফেরত নিতে পারেন।

## পৌঁছানোর পর
পৌঁছানোর **{return_days} দিনের মধ্যে** শিল্পকর্ম ফেরত দিতে চাইতে পারেন, যদি:
- ভাঙা বা ক্ষতিগ্রস্ত অবস্থায় আসে, বা
- বিবরণের সাথে স্পষ্টভাবে না মেলে।

অর্ডারের পাতা থেকে সমস্যার ছবিসহ অনুরোধ করুন। প্যাকিং রেখে দিন।

## এরপর
১. আমাদের দল সাধারণত ২ কর্মদিবসের মধ্যে অনুরোধ দেখে।
২. রাজি হলে জানাই শিল্পকর্ম ফেরত আসতে হবে কি না। লাগলে আমাদের দল আপনার সাথে কথা বলে ব্যবস্থা করে, আর courier-এর খরচ আমরা দিই।
৩. ফেরত এলে (বা ফেরত লাগবে না হলে) ১০ দিনের মধ্যে আপনার bKash বা Nagad নম্বরে টাকা পাঠিয়ে transaction ID জানাই। টাকা পাঠানোর জন্য কোনো চার্জ কাটা হয় না। অনলাইনে টাকা দিয়ে থাকলে একই card, wallet বা bank account-এ ফেরত যায়।

## কত টাকা ফেরত পাবেন
পৌঁছানোর পরে ফেরত নিলে:
- **ফেরত পাবেন:** শিল্পকর্মের জন্য আপনি যা দিয়েছেন (কুপনের ছাড় বাদে), সাথে উপহার মোড়ক আর বীমার টাকা, যদি নিয়ে থাকেন।
- **ফেরত হয় না:** delivery চার্জ আর প্যাকিং চার্জ।
- কোনো অর্ডারের একটা শিল্পকর্ম ফেরত দিলে শুধু সেটার টাকা ফেরত আসে।

উদাহরণ: শিল্পকর্ম ৳৭,৫০০, কুপনে ছাড় ৳৭৫০, delivery ৳১৩০। আপনি দিয়েছেন ৳৬,৮৮০, ফেরত পাবেন ৳৬,৭৫০।

পাঠানোর আগে বাতিল হলে, বা সময়মতো না পৌঁছানোয় বাতিল করলে, delivery চার্জসহ পুরো টাকা ফেরত পাবেন।

## যা ফেরত হয় না
- মত বদলালে, যখন শিল্পকর্ম বিবরণ অনুযায়ীই আছে।
- পৌঁছানোর পরে হওয়া ক্ষতি।
- আপনার অনুরোধে বানানো শিল্পকর্ম, যদি না ক্ষতিগ্রস্ত হয় বা কথামতো না হয়।

ফেরতের সময় শেষ হলে তবেই শিল্পী টাকা পান, তাই সিদ্ধান্ত নেওয়ার সময় আপনার টাকা নিরাপদ।
MD,
            ],
            'shipping' => [
                'title' => 'Delivery', 'title_bn' => 'Delivery', 'footer' => 'help', 'sort' => 2, 'published' => true,
                'body' => <<<'MD'
We deliver anywhere in Bangladesh.

## Charges
The delivery charge depends on where you live (inside or outside Dhaka) and the weight of the parcel. You see it at checkout before you pay. Fragile work such as sculpture gets extra packing, shown in the charge.

## Time
Each artwork page shows how many days (at most 5) the artist needs to pack and send it. In all, your parcel reaches you within 5 days of confirmation inside the same city and within 10 days elsewhere in Bangladesh; a piece made for you takes the time agreed with the artist. You can follow every step on your order page.

## Valuable artworks
For high-value pieces you get a handover code. Give it to the courier only after you have checked the parcel.

## Cash on delivery
Allowed for orders up to {cod_max}. For more, pay by bKash or Nagad first.

## When it arrives
Check the parcel in front of the courier if you can. If something is damaged, take photos and ask for a return within {return_days} days.
MD,
                'body_bn' => <<<'MD'
আমরা বাংলাদেশের যেকোনো জায়গায় পৌঁছে দিই।

## চার্জ
Delivery চার্জ নির্ভর করে আপনি কোথায় থাকেন (ঢাকার ভেতরে না বাইরে) আর পার্সেলের ওজনের ওপর। টাকা দেওয়ার আগে checkout-এ দেখানো হয়। ভাস্কর্যের মতো ভঙ্গুর কাজে বাড়তি প্যাকিং লাগে, যা চার্জে দেখানো থাকে।

## সময়
প্রতিটা শিল্পকর্মের পাতায় লেখা থাকে শিল্পী কত দিনে (সর্বোচ্চ ৫ দিন) প্যাক করে পাঠাবেন। সব মিলিয়ে অর্ডার নিশ্চিত হওয়ার পর একই শহরে ৫ দিনের মধ্যে আর বাংলাদেশের অন্য জায়গায় ১০ দিনের মধ্যে পার্সেল পৌঁছায়; অনুরোধে বানানো শিল্পকর্মে শিল্পীর সাথে ঠিক করা সময় লাগে। অর্ডারের পাতায় প্রতিটা ধাপ দেখতে পারবেন।

## দামি শিল্পকর্ম
বেশি দামের কাজে আপনি একটা হস্তান্তর কোড পাবেন। পার্সেল দেখে নেওয়ার পরই courier-কে কোডটা দিন।

## ক্যাশ অন ডেলিভারি
{cod_max} পর্যন্ত অর্ডারে চলে। এর বেশি হলে আগে bKash বা Nagad-এ টাকা দিন।

## পৌঁছালে
পারলে courier-এর সামনেই পার্সেল দেখে নিন। কিছু ক্ষতিগ্রস্ত হলে ছবি তুলে {return_days} দিনের মধ্যে ফেরতের অনুরোধ করুন।
MD,
            ],
            'contact' => [
                'title' => 'Contact us', 'title_bn' => 'যোগাযোগ', 'footer' => 'help', 'sort' => 3, 'published' => true,
                // The form under this text reaches the team; add a phone, email or address here when you want them shown.
                'body' => "Questions about an order, a payment, selling with us or anything else? Write to us with the form below. We usually reply within 1–2 working days.\n\nFor an order, please give its number (it starts with ART-).",
                'body_bn' => "অর্ডার, টাকা, আমাদের সাথে বিক্রি বা অন্য কিছু নিয়ে প্রশ্ন? নিচের ফর্মে লিখুন। আমরা সাধারণত ১–২ কর্মদিবসের মধ্যে উত্তর দিই।\n\nঅর্ডার নিয়ে লিখলে অর্ডার নম্বরটা দিন (ART- দিয়ে শুরু)।",
            ],
        ];
    }
}
