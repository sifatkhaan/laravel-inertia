<?php

namespace App\Support;

/**
 * First drafts of the site's pages (step 6.1), written from how the site really works. They are a starting
 * point: a lawyer should check Terms, Privacy and the Return policy before launch. Words in {braces} are
 * filled in from the settings when the page is shown, so the numbers always match the site.
 */
class DefaultPages
{
    /** @return array<string, array{title: string, title_bn: string, footer: string, sort: int, published: bool, body: string, body_bn: string}> */
    public static function all(): array
    {
        return [
            'about' => [
                'title' => 'About us', 'title_bn' => 'আমাদের কথা', 'footer' => 'help', 'sort' => 1, 'published' => true,
                'body' => <<<'MD'
Borno Bilash is a marketplace for original art from Bangladesh. Painters, sketch artists, photographers, sculptors and craftspeople from across the country sell their work here, and we deliver it safely to your door.

## How it works
- **Every artist is checked** before they can sell: who they are, and that the work is their own.
- **Every artwork is checked** by our team before it goes on sale.
- **Your money is safe.** The artist is paid only after the artwork reaches you and the return window ({return_days} days) has passed.
- **Originals come with a Certificate of Authenticity** you can check online at any time.

## For artists
If you make original work, you can [apply to sell with us](/artists/join).
MD,
                'body_bn' => <<<'MD'
বর্ণবিলাস বাংলাদেশের মৌলিক শিল্পকর্মের একটা বাজার। দেশের নানা প্রান্তের চিত্রশিল্পী, স্কেচ শিল্পী, আলোকচিত্রী, ভাস্কর আর কারুশিল্পীরা এখানে তাঁদের কাজ বিক্রি করেন, আর আমরা তা নিরাপদে আপনার দরজায় পৌঁছে দিই।

## কীভাবে চলে
- **প্রতিজন শিল্পী যাচাই করা হয়** বিক্রির আগে: তিনি কে, আর কাজটা তাঁর নিজের কি না।
- **প্রতিটা শিল্পকর্ম আমাদের দল দেখে** তারপর বিক্রিতে আসে।
- **আপনার টাকা নিরাপদ।** শিল্পকর্ম আপনার হাতে পৌঁছানোর পর আর ফেরতের সময় ({return_days} দিন) শেষ হলে তবেই শিল্পী টাকা পান।
- **মূল শিল্পকর্মের সাথে সত্যতার সনদ** থাকে, যা যেকোনো সময় অনলাইনে যাচাই করা যায়।

## শিল্পীদের জন্য
আপনি মৌলিক কাজ করলে [আমাদের সাথে বিক্রির আবেদন করুন](/artists/join)।
MD,
            ],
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
- An order is placed when you confirm it. Payment by bKash or Nagad is checked by our team; cash on delivery is allowed up to {cod_max}.
- An artwork is held for you once ordered. If the artist cannot send it, the order is cancelled and any payment is returned.

## 4. What you own
Buying an artwork gives you the physical piece. **The copyright stays with the artist.** You may not copy, print, sell copies of, or use the image for business without the artist's written permission. Bangladesh's Copyright Act, 2023 applies.

## 5. Returns and refunds
See our [Return and refund policy](/p/returns).

## 6. Rules for everyone
- Deal and pay only through {site}. Do not share phone numbers or ask to pay outside the site.
- Do not list or report work dishonestly. Copied work is removed, and anyone can report it from the artwork page.
- Reviews must be honest and about a real purchase.

## 7. Our responsibility
We do our best to check artists and artworks, but descriptions and photos come from the artist. Our liability for any order is limited to the amount you paid for it, except where the law says otherwise.

## 8. Changes
We may update these terms. The date of the latest change is shown on this page. Using the site after a change means you accept it.

## 9. Law
These terms are governed by the laws of Bangladesh.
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
- আপনি নিশ্চিত করলে অর্ডার হয়। bKash বা Nagad-এর টাকা আমাদের দল যাচাই করে; ক্যাশ অন ডেলিভারি {cod_max} পর্যন্ত চলে।
- অর্ডার হলে শিল্পকর্মটা আপনার জন্য রাখা হয়। শিল্পী পাঠাতে না পারলে অর্ডার বাতিল হয় আর টাকা ফেরত দেওয়া হয়।

## ৪. আপনি কীসের মালিক
শিল্পকর্ম কিনলে আপনি বস্তুটার মালিক হন। **কপিরাইট শিল্পীরই থাকে।** শিল্পীর লিখিত অনুমতি ছাড়া ছবিটা কপি, প্রিন্ট, কপি বিক্রি বা ব্যবসায় ব্যবহার করা যাবে না। বাংলাদেশের কপিরাইট আইন, ২০২৩ প্রযোজ্য।

## ৫. ফেরত ও টাকা ফেরত
আমাদের [ফেরত ও টাকা ফেরতের নিয়ম](/p/returns) দেখুন।

## ৬. সবার জন্য নিয়ম
- লেনদেন আর টাকা শুধু {site}-এর মাধ্যমে। ফোন নম্বর দেবেন না, সাইটের বাইরে টাকা চাইবেন না।
- অসৎভাবে কাজ রাখবেন না বা রিপোর্ট করবেন না। কপি করা কাজ সরিয়ে দেওয়া হয়।
- Review সৎ হতে হবে, আর সত্যিকারের কেনা জিনিস নিয়ে।

## ৭. আমাদের দায়
আমরা শিল্পী আর শিল্পকর্ম যাচাইয়ের সর্বোচ্চ চেষ্টা করি, তবে বিবরণ আর ছবি শিল্পীর দেওয়া। আইনে অন্য কিছু না বললে, কোনো অর্ডারে আমাদের দায় সেই অর্ডারে আপনার দেওয়া টাকা পর্যন্ত।

## ৮. পরিবর্তন
আমরা এই শর্ত বদলাতে পারি। শেষ পরিবর্তনের তারিখ এই পাতায় দেখানো থাকে। পরিবর্তনের পর সাইট ব্যবহার করলে আপনি তা মেনে নিচ্ছেন।

## ৯. আইন
এই শর্ত বাংলাদেশের আইন অনুযায়ী চলবে।
MD,
            ],
            'privacy' => [
                'title' => 'Privacy policy', 'title_bn' => 'গোপনীয়তার নীতি', 'footer' => 'legal', 'sort' => 2, 'published' => true,
                'body' => <<<'MD'
We collect only what we need to run {site}, and we never sell your details.

## What we keep
- **Account:** name, email, mobile number, password (stored only as a one-way hash).
- **Orders:** delivery address and phone, what you bought, payment method and transaction ID.
- **Artists:** NID and payout account details, stored encrypted; seen only by the team members who check them.
- **Messages, offers, reviews and requests** you send on the site.
- **Security records:** sign-ins and important actions, with the device's IP address, kept to protect accounts.

## Who sees it
- **The artist** of your order sees the name, address and phone needed to send your parcel, and nothing else.
- **Couriers** get the delivery details for your parcel.
- **Our team** sees what their role needs. Every change to money or accounts is logged.
- Phone numbers, emails and links typed into messages, reviews and requests are hidden from the other side.

## Cookies
We use only the cookies needed to keep you signed in, remember your cart and language, and protect forms. No advertising trackers.

## How long
We keep order and payment records as the law requires for accounts. You can ask us to close your account; we then remove what we are not required to keep.

## Your choices
You can see and change your details on your profile, stop emails about new work from artists you follow, and ask us for a copy of your data or to correct it.
MD,
                'body_bn' => <<<'MD'
{site} চালাতে যা দরকার শুধু তা-ই আমরা রাখি, আর আপনার তথ্য কখনো বিক্রি করি না।

## কী রাখি
- **Account:** নাম, email, মোবাইল নম্বর, পাসওয়ার্ড (শুধু এমনভাবে, যা থেকে আসল পাসওয়ার্ড বের করা যায় না)।
- **অর্ডার:** delivery-র ঠিকানা ও ফোন, কী কিনেছেন, টাকা দেওয়ার মাধ্যম আর transaction ID।
- **শিল্পী:** NID আর টাকা পাঠানোর account, encrypted অবস্থায়; শুধু যাচাইয়ের দায়িত্বে থাকা দলের সদস্যরা দেখেন।
- সাইটে পাঠানো **বার্তা, প্রস্তাব, review আর অনুরোধ**।
- **নিরাপত্তার রেকর্ড:** login আর গুরুত্বপূর্ণ কাজ, যন্ত্রের IP ঠিকানাসহ, account রক্ষার জন্য।

## কে দেখে
- আপনার অর্ডারের **শিল্পী** পার্সেল পাঠাতে যতটুকু দরকার শুধু ততটুকু দেখেন: নাম, ঠিকানা আর ফোন।
- **Courier** আপনার পার্সেলের delivery-র তথ্য পায়।
- **আমাদের দল** তাদের দায়িত্বে যা দরকার তা দেখে। টাকা বা account-এর প্রতিটা পরিবর্তন log-এ থাকে।
- বার্তা, review আর অনুরোধে লেখা ফোন নম্বর, email আর link অন্য পক্ষের কাছে লুকানো থাকে।

## Cookie
শুধু login রাখা, cart আর ভাষা মনে রাখা আর ফর্ম সুরক্ষার cookie ব্যবহার করি। বিজ্ঞাপনের কোনো tracker নেই।

## কত দিন
হিসাবের জন্য আইন যত দিন বলে, অর্ডার আর টাকার রেকর্ড তত দিন রাখি। আপনি account বন্ধ করতে বলতে পারেন; তখন যা রাখা বাধ্যতামূলক নয় তা মুছে দিই।

## আপনার পছন্দ
Profile থেকে তথ্য দেখতে ও বদলাতে পারেন, follow করা শিল্পীর নতুন কাজের email বন্ধ করতে পারেন, আর আপনার তথ্যের কপি চাইতে বা সংশোধন করতে বলতে পারেন।
MD,
            ],
            'returns' => [
                'title' => 'Return and refund policy', 'title_bn' => 'ফেরত ও টাকা ফেরতের নিয়ম', 'footer' => 'legal', 'sort' => 3, 'published' => true,
                'body' => <<<'MD'
## Before it is sent
You can cancel an order until the artist sends it. If you already paid, the full amount comes back to the number you paid from.

## After delivery
You can ask to return an artwork within **{return_days} days** of delivery if it:
- arrived damaged, or
- is clearly not what the listing described.

Ask from your order page, with photos of the problem. Please keep the packing.

## What happens next
1. Our team looks at your request, usually within 2 working days.
2. If we agree, we tell you whether to send the artwork back, and how.
3. Once it is back (or if no return is needed), we send the refund to your bKash or Nagad number and give you the transaction ID.

## Not returnable
- A change of mind, when the artwork is as described.
- Damage after delivery.
- Custom pieces made for you, unless damaged or not as agreed.

The artist is paid only after the return window ends, so your money is safe while you decide.
MD,
                'body_bn' => <<<'MD'
## পাঠানোর আগে
শিল্পী পাঠানোর আগ পর্যন্ত অর্ডার বাতিল করতে পারেন। আগে টাকা দিয়ে থাকলে যে নম্বর থেকে দিয়েছিলেন, সেখানে পুরো টাকা ফেরত আসে।

## পৌঁছানোর পর
পৌঁছানোর **{return_days} দিনের মধ্যে** শিল্পকর্ম ফেরত দিতে চাইতে পারেন, যদি:
- ভাঙা বা ক্ষতিগ্রস্ত অবস্থায় আসে, বা
- বিবরণের সাথে স্পষ্টভাবে না মেলে।

অর্ডারের পাতা থেকে সমস্যার ছবিসহ অনুরোধ করুন। প্যাকিং রেখে দিন।

## এরপর
১. আমাদের দল সাধারণত ২ কর্মদিবসের মধ্যে অনুরোধ দেখে।
২. রাজি হলে জানাই শিল্পকর্ম ফেরত পাঠাতে হবে কি না, আর কীভাবে।
৩. ফেরত এলে (বা ফেরত লাগবে না হলে) আপনার bKash বা Nagad নম্বরে টাকা পাঠিয়ে transaction ID জানাই।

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
Each artwork page shows how many days the artist needs to pack and send it. Delivery then usually takes 1–3 days inside Dhaka and 2–5 days elsewhere. You can follow every step on your order page.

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
প্রতিটা শিল্পকর্মের পাতায় লেখা থাকে শিল্পী কত দিনে প্যাক করে পাঠাবেন। তারপর সাধারণত ঢাকার ভেতরে ১–৩ দিন, বাইরে ২–৫ দিন লাগে। অর্ডারের পাতায় প্রতিটা ধাপ দেখতে পারবেন।

## দামি শিল্পকর্ম
বেশি দামের কাজে আপনি একটা হস্তান্তর কোড পাবেন। পার্সেল দেখে নেওয়ার পরই courier-কে কোডটা দিন।

## ক্যাশ অন ডেলিভারি
{cod_max} পর্যন্ত অর্ডারে চলে। এর বেশি হলে আগে bKash বা Nagad-এ টাকা দিন।

## পৌঁছালে
পারলে courier-এর সামনেই পার্সেল দেখে নিন। কিছু ক্ষতিগ্রস্ত হলে ছবি তুলে {return_days} দিনের মধ্যে ফেরতের অনুরোধ করুন।
MD,
            ],
            'contact' => [
                'title' => 'Contact us', 'title_bn' => 'যোগাযোগ', 'footer' => 'help', 'sort' => 3, 'published' => false,
                'body' => "Add your email, phone and office address here, then publish this page.",
                'body_bn' => "এখানে আপনার email, ফোন আর অফিসের ঠিকানা লিখুন, তারপর পাতাটা প্রকাশ করুন।",
            ],
        ];
    }
}
