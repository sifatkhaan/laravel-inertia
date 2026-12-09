<?php

namespace App\Support;

/**
 * The 8 divisions and 64 districts of Bangladesh. The English name is what is stored;
 * the Bangla name is shown when the site is in Bangla. Addresses (step 3.x) use the same list.
 */
class Bangladesh
{
    public const DIVISIONS = [
        'Barishal' => ['বরিশাল', [
            'Barguna' => 'বরগুনা', 'Barishal' => 'বরিশাল', 'Bhola' => 'ভোলা', 'Jhalokati' => 'ঝালকাঠি',
            'Patuakhali' => 'পটুয়াখালী', 'Pirojpur' => 'পিরোজপুর',
        ]],
        'Chattogram' => ['চট্টগ্রাম', [
            'Bandarban' => 'বান্দরবান', 'Brahmanbaria' => 'ব্রাহ্মণবাড়িয়া', 'Chandpur' => 'চাঁদপুর',
            'Chattogram' => 'চট্টগ্রাম', "Cox's Bazar" => 'কক্সবাজার', 'Cumilla' => 'কুমিল্লা', 'Feni' => 'ফেনী',
            'Khagrachhari' => 'খাগড়াছড়ি', 'Lakshmipur' => 'লক্ষ্মীপুর', 'Noakhali' => 'নোয়াখালী', 'Rangamati' => 'রাঙ্গামাটি',
        ]],
        'Dhaka' => ['ঢাকা', [
            'Dhaka' => 'ঢাকা', 'Faridpur' => 'ফরিদপুর', 'Gazipur' => 'গাজীপুর', 'Gopalganj' => 'গোপালগঞ্জ',
            'Kishoreganj' => 'কিশোরগঞ্জ', 'Madaripur' => 'মাদারীপুর', 'Manikganj' => 'মানিকগঞ্জ', 'Munshiganj' => 'মুন্সীগঞ্জ',
            'Narayanganj' => 'নারায়ণগঞ্জ', 'Narsingdi' => 'নরসিংদী', 'Rajbari' => 'রাজবাড়ী', 'Shariatpur' => 'শরীয়তপুর',
            'Tangail' => 'টাঙ্গাইল',
        ]],
        'Khulna' => ['খুলনা', [
            'Bagerhat' => 'বাগেরহাট', 'Chuadanga' => 'চুয়াডাঙ্গা', 'Jashore' => 'যশোর', 'Jhenaidah' => 'ঝিনাইদহ',
            'Khulna' => 'খুলনা', 'Kushtia' => 'কুষ্টিয়া', 'Magura' => 'মাগুরা', 'Meherpur' => 'মেহেরপুর', 'Narail' => 'নড়াইল',
            'Satkhira' => 'সাতক্ষীরা',
        ]],
        'Mymensingh' => ['ময়মনসিংহ', [
            'Jamalpur' => 'জামালপুর', 'Mymensingh' => 'ময়মনসিংহ', 'Netrokona' => 'নেত্রকোণা', 'Sherpur' => 'শেরপুর',
        ]],
        'Rajshahi' => ['রাজশাহী', [
            'Bogura' => 'বগুড়া', 'Chapainawabganj' => 'চাঁপাইনবাবগঞ্জ', 'Joypurhat' => 'জয়পুরহাট', 'Naogaon' => 'নওগাঁ',
            'Natore' => 'নাটোর', 'Pabna' => 'পাবনা', 'Rajshahi' => 'রাজশাহী', 'Sirajganj' => 'সিরাজগঞ্জ',
        ]],
        'Rangpur' => ['রংপুর', [
            'Dinajpur' => 'দিনাজপুর', 'Gaibandha' => 'গাইবান্ধা', 'Kurigram' => 'কুড়িগ্রাম', 'Lalmonirhat' => 'লালমনিরহাট',
            'Nilphamari' => 'নীলফামারী', 'Panchagarh' => 'পঞ্চগড়', 'Rangpur' => 'রংপুর', 'Thakurgaon' => 'ঠাকুরগাঁও',
        ]],
        'Sylhet' => ['সিলেট', [
            'Habiganj' => 'হবিগঞ্জ', 'Moulvibazar' => 'মৌলভীবাজার', 'Sunamganj' => 'সুনামগঞ্জ', 'Sylhet' => 'সিলেট',
        ]],
    ];

    /** @return string[] */
    public static function divisions(): array
    {
        return array_keys(self::DIVISIONS);
    }

    /** @return string[] */
    public static function districtsOf(?string $division): array
    {
        return array_keys(self::DIVISIONS[$division][1] ?? []);
    }

    /** @return string[] every district key, for checking input */
    public static function districts(): array
    {
        return array_merge(...array_map(fn ($division) => array_keys($division[1]), array_values(self::DIVISIONS)));
    }

    public static function divisionName(?string $division): ?string
    {
        if (!isset(self::DIVISIONS[$division])) {
            return $division;
        }

        return app()->getLocale() === 'bn' ? self::DIVISIONS[$division][0] : $division;
    }

    public static function districtName(?string $district): ?string
    {
        if (app()->getLocale() !== 'bn') {
            return $district;
        }
        foreach (self::DIVISIONS as [, $districts]) {
            if (isset($districts[$district])) {
                return $districts[$district];
            }
        }

        return $district;
    }

    /** Divisions with their districts, named in the current language, for select boxes. */
    public static function options(): array
    {
        $bn = app()->getLocale() === 'bn';

        return collect(self::DIVISIONS)->map(fn ($division, $key) => [
            'value' => $key,
            'label' => $bn ? $division[0] : $key,
            'districts' => collect($division[1])
                ->map(fn ($bnName, $district) => ['value' => $district, 'label' => $bn ? $bnName : $district])
                ->sortBy('label')->values()->all(),
        ])->sortBy('label')->values()->all();
    }
}
