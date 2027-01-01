<?php

namespace Database\Seeders;

use App\Models\Brand;
use Illuminate\Database\Seeder;

/**
 * Starting text for the public brand pages: the official site and a short,
 * neutral description in uz / ru / en, built from a few plain facts (home
 * country, what the company makes). Only brands whose facts are well known
 * are listed; the rest are filled by staff in the admin.
 *
 * Never overwrites what staff wrote: a website or description that is
 * already filled is left alone. Safe to run again.
 */
class BrandInfoSeeder extends Seeder
{
    /** Country names: [uz, ru (after "компания из"), en (after "from")]. */
    private const COUNTRIES = [
        'us' => ['AQSh', 'США', 'the USA'],
        'jp' => ['Yaponiya', 'Японии', 'Japan'],
        'tw' => ['Tayvan', 'Тайваня', 'Taiwan'],
        'kr' => ['Janubiy Koreya', 'Южной Кореи', 'South Korea'],
        'cn' => ['Xitoy', 'Китая', 'China'],
        'de' => ['Germaniya', 'Германии', 'Germany'],
        'fr' => ['Fransiya', 'Франции', 'France'],
        'it' => ['Italiya', 'Италии', 'Italy'],
        'fi' => ['Finlyandiya', 'Финляндии', 'Finland'],
        'ru' => ['Rossiya', 'России', 'Russia'],
    ];

    /** What a company makes: [uz, ru, en]. */
    private const PRODUCTS = [
        'label_printers' => ['yorliq printerlari', 'принтеры этикеток', 'label printers'],
        'receipt_printers' => ['chek printerlari', 'чековые принтеры', 'receipt printers'],
        'mobile_printers' => ['mobil printerlar', 'мобильные принтеры', 'mobile printers'],
        'colour_label_printers' => ['rangli yorliq printerlari', 'принтеры цветных этикеток', 'colour label printers'],
        'scanners' => ['shtrix-kod skanerlari', 'сканеры штрихкодов', 'barcode scanners'],
        'mobile_computers' => ['mobil kompyuterlar (TSD)', 'мобильные компьютеры (ТСД)', 'mobile computers'],
        'ribbons' => ['termotransfer ribbonlar', 'термотрансферные ленты (риббоны)', 'thermal transfer ribbons'],
        'labels' => ['yorliqlar', 'этикетки', 'labels'],
        'label_materials' => ['yorliq materiallari', 'этикеточные материалы', 'label materials'],
        'rfid' => ['RFID yechimlari', 'RFID-решения', 'RFID products'],
        'applicators' => ['yorliq yopishtirish tizimlari', 'системы нанесения этикеток', 'print-and-apply systems'],
        'pos_terminals' => ['savdo terminallari', 'торговые терминалы', 'point-of-sale terminals'],
    ];

    /** brand => [website or null, country, [products], optional note [uz, ru, en]] */
    private const BRANDS = [
        'Zebra' => ['https://www.zebra.com', 'us', ['label_printers', 'scanners', 'mobile_computers', 'ribbons', 'labels']],
        'Honeywell' => ['https://automation.honeywell.com', 'us', ['scanners', 'mobile_computers', 'label_printers']],
        'TSC' => ['https://www.tscprinters.com', 'tw', ['label_printers']],
        'Sato' => ['https://www.sato-global.com', 'jp', ['label_printers', 'labels', 'rfid']],
        'Citizen' => ['https://www.citizen-systems.com', 'jp', ['label_printers', 'receipt_printers', 'mobile_printers']],
        'Godex' => ['https://www.godexintl.com', 'tw', ['label_printers']],
        'Argox' => ['https://www.argox.com', 'tw', ['label_printers', 'scanners']],
        'Bixolon' => ['https://www.bixolon.com', 'kr', ['label_printers', 'receipt_printers', 'mobile_printers']],
        'Cab' => ['https://www.cab.de', 'de', ['label_printers', 'applicators']],
        'Toshiba TEC' => ['https://www.toshibatec.com', 'jp', ['label_printers']],
        'Epson' => ['https://www.epson.com', 'jp', ['colour_label_printers', 'receipt_printers']],
        'Postek' => ['https://www.postek.com.cn', 'cn', ['label_printers']],
        'Printronix' => ['https://www.printronixautoid.com', 'us', ['label_printers'], [
            'Printronix Auto ID sanoat uchun termal printerlar chiqaradi va TSC guruhiga kiradi.',
            'Printronix Auto ID выпускает промышленные термопринтеры и входит в группу TSC.',
            'Printronix Auto ID makes industrial thermal printers and is part of the TSC group.',
        ]],
        'Gainscha' => ['https://www.gainscha.com', 'cn', ['label_printers', 'receipt_printers']],
        'HPRT' => ['https://www.hprt.com', 'cn', ['label_printers', 'receipt_printers', 'mobile_printers']],
        'iDPRT' => ['https://www.idprt.com', 'cn', ['label_printers', 'mobile_printers']],
        'Xprinter' => ['https://www.xprintertech.com', 'cn', ['receipt_printers', 'label_printers']],
        'Rongta' => ['https://www.rongtatech.com', 'cn', ['receipt_printers', 'label_printers']],
        'Sewoo' => ['https://www.miniprinter.com', 'kr', ['receipt_printers', 'label_printers', 'mobile_printers']],
        'Datalogic' => ['https://www.datalogic.com', 'it', ['scanners', 'mobile_computers']],
        'Newland' => ['https://www.newland-id.com', 'cn', ['scanners', 'mobile_computers']],
        'Unitech' => ['https://www.ute.com', 'tw', ['scanners', 'mobile_computers']],
        'Cipherlab' => ['https://www.cipherlab.com', 'tw', ['scanners', 'mobile_computers']],
        'Opticon' => ['https://www.opticon.com', 'jp', ['scanners']],
        'Zebex' => ['https://www.zebex.com', 'tw', ['scanners']],
        'Mindeo' => ['https://www.mindeo.com', 'cn', ['scanners', 'mobile_computers']],
        'Urovo' => ['https://www.urovo.com', 'cn', ['mobile_computers', 'scanners', 'label_printers']],
        'Chainway' => ['https://www.chainway.net', 'cn', ['mobile_computers', 'rfid']],
        'Seuic' => ['https://www.seuic.com', 'cn', ['mobile_computers']],
        'iData' => ['https://www.idataglobal.com', 'cn', ['mobile_computers']],
        'Point Mobile' => ['https://www.pointmobile.com', 'kr', ['mobile_computers', 'scanners']],
        'M3 Mobile' => ['https://www.m3mobile.net', 'kr', ['mobile_computers']],
        'Bluebird' => ['https://www.bluebirdcorp.com', 'kr', ['mobile_computers']],
        'Sunmi' => ['https://www.sunmi.com', 'cn', ['pos_terminals', 'mobile_computers']],
        'Mertech' => ['https://mertech.ru', 'ru', ['scanners', 'mobile_computers', 'label_printers']],
        'Armor' => ['https://www.armor-iimak.com', 'fr', ['ribbons'], [
            'Kompaniya ARMOR-IIMAK nomi bilan ishlaydi; ribbonlari wax, wax-resin va resin turlarida chiqariladi.',
            'Компания работает под именем ARMOR-IIMAK; риббоны выпускаются типов wax, wax-resin и resin.',
            'The company trades as ARMOR-IIMAK; its ribbons come in wax, wax-resin and resin grades.',
        ]],
        // A brand, not a company: only the note is used.
        'Inkanto' => ['https://www.inkanto.com', 'fr', [], [
            'inkanto — ARMOR-IIMAK kompaniyasining termotransfer ribbonlar brendi.',
            'inkanto — бренд термотрансферных лент компании ARMOR-IIMAK.',
            'inkanto is the thermal transfer ribbon brand of ARMOR-IIMAK.',
        ]],
        'DNP' => ['https://www.dnpribbons.com', 'jp', ['ribbons'], [
            'DNP — Dai Nippon Printing kompaniyasining qisqa nomi.',
            'DNP — сокращённое название компании Dai Nippon Printing.',
            'DNP is short for Dai Nippon Printing.',
        ]],
        'Ricoh' => ['https://www.ricoh.com', 'jp', ['ribbons', 'label_materials']],
        'Avery Dennison' => ['https://www.averydennison.com', 'us', ['label_materials', 'rfid']],
        'UPM Raflatac' => ['https://www.upmraflatac.com', 'fi', ['label_materials']],
        'Lintec' => ['https://www.lintec-global.com', 'jp', ['label_materials']],
        'Symbol' => [null, 'us', ['scanners', 'mobile_computers'], [
            'Symbol 2014-yildan Zebra Technologies tarkibida; uning skaner va terminallari hozir Zebra nomi bilan chiqariladi.',
            'С 2014 года Symbol входит в Zebra Technologies; её сканеры и терминалы теперь выпускаются под именем Zebra.',
            'Symbol has been part of Zebra Technologies since 2014; its scanners and terminals are now sold under the Zebra name.',
        ]],
        "Datamax-O'Neil" => [null, 'us', ['label_printers', 'mobile_printers'], [
            "Datamax-O'Neil 2015-yildan Honeywell tarkibida; printerlari hozir Honeywell nomi bilan chiqariladi.",
            "С 2015 года Datamax-O'Neil входит в Honeywell; её принтеры теперь выпускаются под именем Honeywell.",
            "Datamax-O'Neil has been part of Honeywell since 2015; its printers are now sold under the Honeywell name.",
        ]],
    ];

    public function run(): void
    {
        static::apply();
    }

    public static function apply(): void
    {
        foreach (self::BRANDS as $name => $facts) {
            $brand = Brand::where('name', $name)->whereNull('seller_id')->first();

            if (! $brand) {
                continue;
            }

            $changes = [];

            if (blank($brand->website) && filled($facts[0])) {
                $changes['website'] = $facts[0];
            }

            if (blank(array_filter((array) $brand->description))) {
                $changes['description'] = static::describe($name, $facts[1], $facts[2], $facts[3] ?? null);
            }

            if ($changes !== []) {
                $brand->forceFill($changes)->save();
            }
        }
    }

    /**
     * @param  list<string>  $products
     * @param  array{0: string, 1: string, 2: string}|null  $note
     * @return array{uz: string, ru: string, en: string}
     */
    public static function describe(string $name, string $country, array $products, ?array $note = null): array
    {
        if ($products === [] && $note) {
            return ['uz' => $note[0], 'ru' => $note[1], 'en' => $note[2]];
        }

        $list = fn (int $i, string $and) => static::sentenceList(array_map(fn (string $key) => self::PRODUCTS[$key][$i], $products), $and);
        [$uz, $ru, $en] = self::COUNTRIES[$country];

        $text = [
            'uz' => "{$name} — {$uz} kompaniyasi. ".static::capital($list(0, 'va')).' ishlab chiqaradi.',
            'ru' => "{$name} — компания из {$ru}. Выпускает ".$list(1, 'и').'.',
            'en' => "{$name} is a company from {$en}. It makes ".$list(2, 'and').'.',
        ];

        if ($note) {
            foreach (['uz', 'ru', 'en'] as $i => $locale) {
                $text[$locale] .= "\n\n".$note[$i];
            }
        }

        return $text;
    }

    /** "a", "a and b", "a, b and c". */
    private static function sentenceList(array $items, string $and): string
    {
        $last = array_pop($items);

        return $items === [] ? $last : implode(', ', $items)." {$and} {$last}";
    }

    private static function capital(string $text): string
    {
        return mb_strtoupper(mb_substr($text, 0, 1)).mb_substr($text, 1);
    }
}
