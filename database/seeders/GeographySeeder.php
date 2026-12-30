<?php

namespace Database\Seeders;

use App\Models\City;
use App\Models\Country;
use App\Models\Region;
use Illuminate\Database\Seeder;

class GeographySeeder extends Seeder
{
    /**
     * Seeds Uzbekistan's real administrative divisions: the Republic of
     * Karakalpakstan + 12 regions (viloyat) + Tashkent City (its own
     * first-level unit, not part of Tashkent Region) — modeled as 14
     * "regions" so the Country -> Region -> City shape stays uniform rather
     * than special-casing Tashkent City. Each region lists its
     * administrative center and larger cities first, then its other cities
     * (Khorezm also has its district centers, as it has only three cities).
     *
     * Safe to re-run: rows are matched on the English name, so changing an
     * 'en' value here creates a second city instead of renaming the first.
     */
    public function run(): void
    {
        $country = Country::updateOrCreate(
            ['name->en' => 'Uzbekistan'],
            [
                'name' => [
                    'uz' => "O'zbekiston",
                    'ru' => 'Узбекистан',
                    'en' => 'Uzbekistan',
                ],
                'sort_order' => 0,
            ],
        );

        $regions = [
            [
                'name' => ['uz' => "Qoraqalpog'iston Respublikasi", 'ru' => 'Республика Каракалпакстан', 'en' => 'Republic of Karakalpakstan'],
                'cities' => [
                    ['uz' => 'Nukus', 'ru' => 'Нукус', 'en' => 'Nukus'],
                    ['uz' => 'Beruniy', 'ru' => 'Беруни', 'en' => 'Beruniy'],
                    ['uz' => "Bo'ston", 'ru' => 'Бустан', 'en' => 'Buston'],
                    ['uz' => 'Chimboy', 'ru' => 'Чимбай', 'en' => 'Chimbay'],
                    ['uz' => "Mang'it", 'ru' => 'Мангит', 'en' => 'Mangit'],
                    ['uz' => "Mo'ynoq", 'ru' => 'Муйнак', 'en' => 'Moynaq'],
                    ['uz' => "Qo'ng'irot", 'ru' => 'Кунград', 'en' => 'Kungrad'],
                    ['uz' => 'Shumanay', 'ru' => 'Шуманай', 'en' => 'Shumanay'],
                    ['uz' => 'Taxiatosh', 'ru' => 'Тахиаташ', 'en' => 'Takhiatash'],
                    ['uz' => "To'rtko'l", 'ru' => 'Турткуль', 'en' => 'Turtkul'],
                    ['uz' => 'Xalqobod', 'ru' => 'Халкабад', 'en' => 'Khalkabad'],
                    ['uz' => "Xo'jayli", 'ru' => 'Ходжейли', 'en' => 'Khodjeyli'],
                ],
            ],
            [
                'name' => ['uz' => 'Andijon viloyati', 'ru' => 'Андижанская область', 'en' => 'Andijan Region'],
                'cities' => [
                    ['uz' => 'Andijon', 'ru' => 'Андижан', 'en' => 'Andijan'],
                    ['uz' => 'Asaka', 'ru' => 'Асака', 'en' => 'Asaka'],
                    ['uz' => 'Shahrixon', 'ru' => 'Шахрихан', 'en' => 'Shahrikhan'],
                    ['uz' => 'Xonobod', 'ru' => 'Ханабад', 'en' => 'Khanabad'],
                    ['uz' => 'Jalaquduq', 'ru' => 'Джалакудук', 'en' => 'Jalaquduq'],
                    ['uz' => 'Marhamat', 'ru' => 'Мархамат', 'en' => 'Marhamat'],
                    ['uz' => 'Paxtaobod', 'ru' => 'Пахтаабад', 'en' => 'Pakhtaabad'],
                    ['uz' => "Poytug'", 'ru' => 'Пайтуг', 'en' => 'Paytug'],
                    ['uz' => "Qo'rg'ontepa", 'ru' => 'Кургантепа', 'en' => 'Kurgantepa'],
                    ['uz' => 'Qorasuv', 'ru' => 'Карасу', 'en' => 'Karasu'],
                    ['uz' => "Xo'jaobod", 'ru' => 'Ходжаабад', 'en' => 'Khodjaabad'],
                ],
            ],
            [
                'name' => ['uz' => 'Buxoro viloyati', 'ru' => 'Бухарская область', 'en' => 'Bukhara Region'],
                'cities' => [
                    ['uz' => 'Buxoro', 'ru' => 'Бухара', 'en' => 'Bukhara'],
                    ['uz' => 'Kogon', 'ru' => 'Каган', 'en' => 'Kagan'],
                    ['uz' => "G'ijduvon", 'ru' => 'Гиждуван', 'en' => 'Gijduvan'],
                    ['uz' => "G'alaosiyo", 'ru' => 'Галаасия', 'en' => 'Galaasiya'],
                    ['uz' => 'Gazli', 'ru' => 'Газли', 'en' => 'Gazli'],
                    ['uz' => 'Olot', 'ru' => 'Алат', 'en' => 'Alat'],
                    ['uz' => "Qorako'l", 'ru' => 'Каракуль', 'en' => 'Karakul'],
                    ['uz' => 'Qorovulbozor', 'ru' => 'Караулбазар', 'en' => 'Karaulbazar'],
                    ['uz' => 'Romitan', 'ru' => 'Ромитан', 'en' => 'Romitan'],
                    ['uz' => 'Shofirkon', 'ru' => 'Шафиркан', 'en' => 'Shafirkan'],
                    ['uz' => 'Vobkent', 'ru' => 'Вабкент', 'en' => 'Vabkent'],
                ],
            ],
            [
                'name' => ['uz' => "Farg'ona viloyati", 'ru' => 'Ферганская область', 'en' => 'Fergana Region'],
                'cities' => [
                    ['uz' => "Farg'ona", 'ru' => 'Фергана', 'en' => 'Fergana'],
                    ['uz' => "Qo'qon", 'ru' => 'Коканд', 'en' => 'Kokand'],
                    ['uz' => 'Marg\'ilon', 'ru' => 'Маргилан', 'en' => 'Margilan'],
                    ['uz' => 'Quvasoy', 'ru' => 'Кувасай', 'en' => 'Kuvasay'],
                    ['uz' => 'Beshariq', 'ru' => 'Бешарык', 'en' => 'Beshariq'],
                    ['uz' => 'Quva', 'ru' => 'Кува', 'en' => 'Kuva'],
                    ['uz' => 'Rishton', 'ru' => 'Риштан', 'en' => 'Rishtan'],
                    ['uz' => 'Yaypan', 'ru' => 'Яйпан', 'en' => 'Yaypan'],
                ],
            ],
            [
                'name' => ['uz' => 'Jizzax viloyati', 'ru' => 'Джизакская область', 'en' => 'Jizzakh Region'],
                'cities' => [
                    ['uz' => 'Jizzax', 'ru' => 'Джизак', 'en' => 'Jizzakh'],
                    ['uz' => 'Dashtobod', 'ru' => 'Даштабад', 'en' => 'Dashtabad'],
                    ['uz' => "Do'stlik", 'ru' => 'Дустлик', 'en' => 'Dustlik'],
                    ['uz' => "G'allaorol", 'ru' => 'Галляарал', 'en' => 'Gallaorol'],
                    ['uz' => 'Gagarin', 'ru' => 'Гагарин', 'en' => 'Gagarin'],
                    ['uz' => 'Paxtakor', 'ru' => 'Пахтакор', 'en' => 'Pakhtakor'],
                ],
            ],
            [
                'name' => ['uz' => 'Namangan viloyati', 'ru' => 'Наманганская область', 'en' => 'Namangan Region'],
                'cities' => [
                    ['uz' => 'Namangan', 'ru' => 'Наманган', 'en' => 'Namangan'],
                    ['uz' => 'Chortoq', 'ru' => 'Чартак', 'en' => 'Chartak'],
                    ['uz' => 'Chust', 'ru' => 'Чуст', 'en' => 'Chust'],
                    ['uz' => 'Haqqulobod', 'ru' => 'Хаккулабад', 'en' => 'Khakkulabad'],
                    ['uz' => 'Kosonsoy', 'ru' => 'Касансай', 'en' => 'Kasansay'],
                    ['uz' => 'Pop', 'ru' => 'Пап', 'en' => 'Pap'],
                    ['uz' => "To'raqo'rg'on", 'ru' => 'Туракурган', 'en' => 'Turakurgan'],
                    ['uz' => "Uchqo'rg'on", 'ru' => 'Учкурган', 'en' => 'Uchkurgan'],
                ],
            ],
            [
                'name' => ['uz' => 'Navoiy viloyati', 'ru' => 'Навоийская область', 'en' => 'Navoiy Region'],
                'cities' => [
                    ['uz' => 'Navoiy', 'ru' => 'Навои', 'en' => 'Navoiy'],
                    ['uz' => 'Zarafshon', 'ru' => 'Зарафшан', 'en' => 'Zarafshan'],
                    ['uz' => "G'ozg'on", 'ru' => 'Газган', 'en' => 'Gazgan'],
                    ['uz' => 'Nurota', 'ru' => 'Нурата', 'en' => 'Nurata'],
                    ['uz' => 'Qiziltepa', 'ru' => 'Кызылтепа', 'en' => 'Kyzyltepa'],
                    ['uz' => 'Uchquduq', 'ru' => 'Учкудук', 'en' => 'Uchkuduk'],
                    ['uz' => 'Yangirabot', 'ru' => 'Янгирабад', 'en' => 'Yangirabot'],
                ],
            ],
            [
                'name' => ['uz' => 'Qashqadaryo viloyati', 'ru' => 'Кашкадарьинская область', 'en' => 'Qashqadaryo Region'],
                'cities' => [
                    ['uz' => 'Qarshi', 'ru' => 'Карши', 'en' => 'Qarshi'],
                    ['uz' => 'Shahrisabz', 'ru' => 'Шахрисабз', 'en' => 'Shahrisabz'],
                    ['uz' => 'Beshkent', 'ru' => 'Бешкент', 'en' => 'Beshkent'],
                    ['uz' => 'Chiroqchi', 'ru' => 'Чиракчи', 'en' => 'Chirakchi'],
                    ['uz' => "G'uzor", 'ru' => 'Гузар', 'en' => 'Guzar'],
                    ['uz' => 'Kitob', 'ru' => 'Китаб', 'en' => 'Kitab'],
                    ['uz' => 'Koson', 'ru' => 'Касан', 'en' => 'Kasan'],
                    ['uz' => 'Muborak', 'ru' => 'Мубарек', 'en' => 'Mubarek'],
                    ['uz' => 'Qamashi', 'ru' => 'Камаши', 'en' => 'Kamashi'],
                    ['uz' => 'Tallimarjon', 'ru' => 'Талимарджан', 'en' => 'Talimarjan'],
                    ['uz' => "Yakkabog'", 'ru' => 'Яккабаг', 'en' => 'Yakkabag'],
                    ['uz' => 'Yangi Nishon', 'ru' => 'Янги-Нишан', 'en' => 'Yangi Nishon'],
                ],
            ],
            [
                'name' => ['uz' => 'Samarqand viloyati', 'ru' => 'Самаркандская область', 'en' => 'Samarqand Region'],
                'cities' => [
                    ['uz' => 'Samarqand', 'ru' => 'Самарканд', 'en' => 'Samarqand'],
                    ['uz' => 'Kattaqo\'rg\'on', 'ru' => 'Каттакурган', 'en' => 'Kattaqurgan'],
                    ['uz' => 'Urgut', 'ru' => 'Ургут', 'en' => 'Urgut'],
                    ['uz' => "Bulung'ur", 'ru' => 'Булунгур', 'en' => 'Bulungur'],
                    ['uz' => 'Chelak', 'ru' => 'Челек', 'en' => 'Chelek'],
                    ['uz' => 'Ishtixon', 'ru' => 'Иштыхан', 'en' => 'Ishtikhan'],
                    ['uz' => 'Jomboy', 'ru' => 'Джамбай', 'en' => 'Jambay'],
                    ['uz' => 'Juma', 'ru' => 'Джума', 'en' => 'Juma'],
                    ['uz' => 'Nurobod', 'ru' => 'Нурабад', 'en' => 'Nurabad'],
                    ['uz' => 'Oqtosh', 'ru' => 'Акташ', 'en' => 'Aktash'],
                    ['uz' => 'Payariq', 'ru' => 'Пайарык', 'en' => 'Payariq'],
                ],
            ],
            [
                'name' => ['uz' => 'Sirdaryo viloyati', 'ru' => 'Сырдарьинская область', 'en' => 'Sirdaryo Region'],
                'cities' => [
                    ['uz' => 'Guliston', 'ru' => 'Гулистан', 'en' => 'Guliston'],
                    ['uz' => 'Yangiyer', 'ru' => 'Янгиер', 'en' => 'Yangiyer'],
                    ['uz' => 'Baxt', 'ru' => 'Бахт', 'en' => 'Bakht'],
                    ['uz' => 'Shirin', 'ru' => 'Ширин', 'en' => 'Shirin'],
                    ['uz' => 'Sirdaryo', 'ru' => 'Сырдарья', 'en' => 'Sirdaryo'],
                ],
            ],
            [
                'name' => ['uz' => 'Surxondaryo viloyati', 'ru' => 'Сурхандарьинская область', 'en' => 'Surxondaryo Region'],
                'cities' => [
                    ['uz' => 'Termiz', 'ru' => 'Термез', 'en' => 'Termiz'],
                    ['uz' => 'Denov', 'ru' => 'Денау', 'en' => 'Denau'],
                    ['uz' => 'Boysun', 'ru' => 'Байсун', 'en' => 'Baysun'],
                    ['uz' => "Jarqo'rg'on", 'ru' => 'Джаркурган', 'en' => 'Jarkurgan'],
                    ['uz' => "Qumqo'rg'on", 'ru' => 'Кумкурган', 'en' => 'Kumkurgan'],
                    ['uz' => "Sharg'un", 'ru' => 'Шаргунь', 'en' => 'Shargun'],
                    ['uz' => 'Sherobod', 'ru' => 'Шерабад', 'en' => 'Sherabad'],
                    ['uz' => "Sho'rchi", 'ru' => 'Шурчи', 'en' => 'Shurchi'],
                ],
            ],
            [
                'name' => ['uz' => 'Toshkent viloyati', 'ru' => 'Ташкентская область', 'en' => 'Tashkent Region'],
                'cities' => [
                    ['uz' => 'Nurafshon', 'ru' => 'Нурафшан', 'en' => 'Nurafshon'],
                    ['uz' => 'Chirchiq', 'ru' => 'Чирчик', 'en' => 'Chirchiq'],
                    ['uz' => 'Angren', 'ru' => 'Ангрен', 'en' => 'Angren'],
                    ['uz' => 'Olmaliq', 'ru' => 'Алмалык', 'en' => 'Almalyk'],
                    ['uz' => 'Bekobod', 'ru' => 'Бекабад', 'en' => 'Bekabad'],
                    ['uz' => 'Ohangaron', 'ru' => 'Ахангаран', 'en' => 'Akhangaran'],
                    ['uz' => "Yangiyo'l", 'ru' => 'Янгиюль', 'en' => 'Yangiyul'],
                    ['uz' => "Bo'ka", 'ru' => 'Бука', 'en' => 'Buka'],
                    ['uz' => 'Chinoz', 'ru' => 'Чиназ', 'en' => 'Chinaz'],
                    ['uz' => "Do'stobod", 'ru' => 'Дустабад', 'en' => 'Dustabad'],
                    ['uz' => "G'azalkent", 'ru' => 'Газалкент', 'en' => 'Gazalkent'],
                    ['uz' => 'Keles', 'ru' => 'Келес', 'en' => 'Keles'],
                    ['uz' => "Oqqo'rg'on", 'ru' => 'Аккурган', 'en' => 'Akkurgan'],
                    ['uz' => 'Parkent', 'ru' => 'Паркент', 'en' => 'Parkent'],
                    ['uz' => 'Piskent', 'ru' => 'Пскент', 'en' => 'Piskent'],
                    ['uz' => 'Yangiobod', 'ru' => 'Янгиабад', 'en' => 'Yangiabad'],
                ],
            ],
            [
                'name' => ['uz' => 'Xorazm viloyati', 'ru' => 'Хорезмская область', 'en' => 'Khorezm Region'],
                'cities' => [
                    ['uz' => 'Urganch', 'ru' => 'Ургенч', 'en' => 'Urgench'],
                    ['uz' => 'Xiva', 'ru' => 'Хива', 'en' => 'Khiva'],
                    ['uz' => 'Pitnak', 'ru' => 'Питнак', 'en' => 'Pitnak'],
                    ['uz' => "Bog'ot", 'ru' => 'Багат', 'en' => 'Bagat'],
                    ['uz' => 'Gurlan', 'ru' => 'Гурлен', 'en' => 'Gurlan'],
                    ['uz' => 'Hazorasp', 'ru' => 'Хазарасп', 'en' => 'Khazarasp'],
                    ['uz' => "Qo'shko'pir", 'ru' => 'Кошкупыр', 'en' => 'Koshkupir'],
                    ['uz' => 'Shovot', 'ru' => 'Шават', 'en' => 'Shavat'],
                    ['uz' => 'Xonqa', 'ru' => 'Ханка', 'en' => 'Khanka'],
                    ['uz' => 'Yangiariq', 'ru' => 'Янгиарык', 'en' => 'Yangiariq'],
                ],
            ],
            [
                'name' => ['uz' => 'Toshkent shahri', 'ru' => 'город Ташкент', 'en' => 'Tashkent City'],
                'cities' => [
                    ['uz' => 'Toshkent', 'ru' => 'Ташкент', 'en' => 'Tashkent'],
                ],
            ],
        ];

        foreach ($regions as $index => $regionData) {
            $region = Region::updateOrCreate(
                ['country_id' => $country->id, 'name->en' => $regionData['name']['en']],
                [
                    'name' => $regionData['name'],
                    'sort_order' => $index,
                ],
            );

            foreach ($regionData['cities'] as $cityIndex => $cityName) {
                City::updateOrCreate(
                    ['region_id' => $region->id, 'name->en' => $cityName['en']],
                    [
                        'name' => $cityName,
                        'sort_order' => $cityIndex,
                    ],
                );
            }
        }
    }
}
