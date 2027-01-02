<?php

declare(strict_types=1);

namespace Pushery\WireKit\Support;

/**
 * Every country's international dialing code, as a table this package carries itself.
 *
 * The country picker's recipe argues, correctly, that country data needs no dependency: the `intl`
 * extension already carries the Unicode CLDR, so it names and sorts every country for free, and a
 * Composer package bundling the same data would be megabytes for nothing.
 *
 * That argument does not extend to phone numbers, and the difference is why this file exists:
 * ICU's `telephoneCodeData` bundle is not reachable through PHP, so `intl` knows no dialing code
 * at all.
 *
 * What it would take to know more than this table does — a national format per country, and a real
 * validity check — is metadata measured in megabytes, and it is the reason a phone field usually
 * arrives with a dependency attached. This table is the part that is small: 245 rows, about 3 KB,
 * enough to show `+49` beside a field and to assemble an E.164 value from it. Anything past that
 * is an application's own choice, documented as a recipe rather than taken here.
 *
 * The rows are generated from the canonical upstream dataset, never typed by hand. A mistyped
 * dialing code is the one defect in this file that no test can catch: there is no oracle for "+268
 * is really Eswatini" short of the dataset itself.
 *
 * Source: `giggsey/libphonenumber-for-php-lite` 9.0.39. That package is not a dependency here — it
 * is the generator's input, installed in a scratch directory, run once, and discarded. To
 * regenerate, in a directory outside this package:
 *
 *     composer require giggsey/libphonenumber-for-php-lite
 *     php -r 'require "vendor/autoload.php";
 *         $u = \libphonenumber\PhoneNumberUtil::getInstance();
 *         $r = $u->getSupportedRegions(); sort($r);
 *         foreach ($r as $c) { printf("%s => %d,\n", var_export($c, true), $u->getCountryCodeForRegion($c)); }'
 *
 * Keep the rows sorted by region and check a handful of codes against something that is not the
 * generator — a generated expectation agrees with a broken generator.
 */
final class DialingCodes
{
    /**
     * ISO 3166-1 alpha-2 region code to its international dialing code, without the leading plus.
     *
     * Several regions share one code — `US`, `CA` and the Caribbean regions are all 1 — so this
     * maps in one direction only. Going back from a code to a country takes a choice, which
     * `split()` makes: the country is state the field holds, and a number alone cannot say it.
     *
     * @var array<string, int>
     */
    private const CODES = [
        'AC' => 247, 'AD' => 376, 'AE' => 971, 'AF' => 93, 'AG' => 1, 'AI' => 1, 'AL' => 355, 'AM' => 374,
        'AO' => 244, 'AR' => 54, 'AS' => 1, 'AT' => 43, 'AU' => 61, 'AW' => 297, 'AX' => 358, 'AZ' => 994,
        'BA' => 387, 'BB' => 1, 'BD' => 880, 'BE' => 32, 'BF' => 226, 'BG' => 359, 'BH' => 973,
        'BI' => 257, 'BJ' => 229, 'BL' => 590, 'BM' => 1, 'BN' => 673, 'BO' => 591, 'BQ' => 599,
        'BR' => 55, 'BS' => 1, 'BT' => 975, 'BW' => 267, 'BY' => 375, 'BZ' => 501, 'CA' => 1, 'CC' => 61,
        'CD' => 243, 'CF' => 236, 'CG' => 242, 'CH' => 41, 'CI' => 225, 'CK' => 682, 'CL' => 56,
        'CM' => 237, 'CN' => 86, 'CO' => 57, 'CR' => 506, 'CU' => 53, 'CV' => 238, 'CW' => 599, 'CX' => 61,
        'CY' => 357, 'CZ' => 420, 'DE' => 49, 'DJ' => 253, 'DK' => 45, 'DM' => 1, 'DO' => 1, 'DZ' => 213,
        'EC' => 593, 'EE' => 372, 'EG' => 20, 'EH' => 212, 'ER' => 291, 'ES' => 34, 'ET' => 251,
        'FI' => 358, 'FJ' => 679, 'FK' => 500, 'FM' => 691, 'FO' => 298, 'FR' => 33, 'GA' => 241,
        'GB' => 44, 'GD' => 1, 'GE' => 995, 'GF' => 594, 'GG' => 44, 'GH' => 233, 'GI' => 350, 'GL' => 299,
        'GM' => 220, 'GN' => 224, 'GP' => 590, 'GQ' => 240, 'GR' => 30, 'GT' => 502, 'GU' => 1,
        'GW' => 245, 'GY' => 592, 'HK' => 852, 'HN' => 504, 'HR' => 385, 'HT' => 509, 'HU' => 36,
        'ID' => 62, 'IE' => 353, 'IL' => 972, 'IM' => 44, 'IN' => 91, 'IO' => 246, 'IQ' => 964, 'IR' => 98,
        'IS' => 354, 'IT' => 39, 'JE' => 44, 'JM' => 1, 'JO' => 962, 'JP' => 81, 'KE' => 254, 'KG' => 996,
        'KH' => 855, 'KI' => 686, 'KM' => 269, 'KN' => 1, 'KP' => 850, 'KR' => 82, 'KW' => 965, 'KY' => 1,
        'KZ' => 7, 'LA' => 856, 'LB' => 961, 'LC' => 1, 'LI' => 423, 'LK' => 94, 'LR' => 231, 'LS' => 266,
        'LT' => 370, 'LU' => 352, 'LV' => 371, 'LY' => 218, 'MA' => 212, 'MC' => 377, 'MD' => 373,
        'ME' => 382, 'MF' => 590, 'MG' => 261, 'MH' => 692, 'MK' => 389, 'ML' => 223, 'MM' => 95,
        'MN' => 976, 'MO' => 853, 'MP' => 1, 'MQ' => 596, 'MR' => 222, 'MS' => 1, 'MT' => 356, 'MU' => 230,
        'MV' => 960, 'MW' => 265, 'MX' => 52, 'MY' => 60, 'MZ' => 258, 'NA' => 264, 'NC' => 687,
        'NE' => 227, 'NF' => 672, 'NG' => 234, 'NI' => 505, 'NL' => 31, 'NO' => 47, 'NP' => 977,
        'NR' => 674, 'NU' => 683, 'NZ' => 64, 'OM' => 968, 'PA' => 507, 'PE' => 51, 'PF' => 689,
        'PG' => 675, 'PH' => 63, 'PK' => 92, 'PL' => 48, 'PM' => 508, 'PR' => 1, 'PS' => 970, 'PT' => 351,
        'PW' => 680, 'PY' => 595, 'QA' => 974, 'RE' => 262, 'RO' => 40, 'RS' => 381, 'RU' => 7,
        'RW' => 250, 'SA' => 966, 'SB' => 677, 'SC' => 248, 'SD' => 249, 'SE' => 46, 'SG' => 65,
        'SH' => 290, 'SI' => 386, 'SJ' => 47, 'SK' => 421, 'SL' => 232, 'SM' => 378, 'SN' => 221,
        'SO' => 252, 'SR' => 597, 'SS' => 211, 'ST' => 239, 'SV' => 503, 'SX' => 1, 'SY' => 963,
        'SZ' => 268, 'TA' => 290, 'TC' => 1, 'TD' => 235, 'TG' => 228, 'TH' => 66, 'TJ' => 992,
        'TK' => 690, 'TL' => 670, 'TM' => 993, 'TN' => 216, 'TO' => 676, 'TR' => 90, 'TT' => 1,
        'TV' => 688, 'TW' => 886, 'TZ' => 255, 'UA' => 380, 'UG' => 256, 'US' => 1, 'UY' => 598,
        'UZ' => 998, 'VA' => 39, 'VC' => 1, 'VE' => 58, 'VG' => 1, 'VI' => 1, 'VN' => 84, 'VU' => 678,
        'WF' => 681, 'WS' => 685, 'XK' => 383, 'YE' => 967, 'YT' => 262, 'ZA' => 27, 'ZM' => 260,
        'ZW' => 263,
    ];

    /**
     * The national trunk prefix a region puts in front of a local number, where it has one.
     *
     * This is the digit a reader types and E.164 does not carry. A German number written
     * `0151 23456789` is `+4915123456789` once the country code is in front: the `0` is a
     * national-format artifact and disappears. Dropping it is correct for 144 of the 245 regions
     * here — and wrong for the other 101, which have no trunk prefix at all, so a leading digit
     * there is part of the number.
     *
     * Italy is the example worth remembering, because it looks like the German case and is not:
     * it has no trunk prefix, so `06…` stays `+3906…` and stripping the zero would delete a real
     * digit from a Rome landline.
     *
     * Only four distinct values occur across every region — `0` (113 times), `1` (26), `8` (4)
     * and `06` (1) — so this is a small table rather than the formatting metadata it looks like
     * the start of. It answers exactly one question, and deliberately not the next one: how a
     * number should be grouped for display is per-region data measured in megabytes, and this
     * package does not have it.
     *
     * Generated alongside codes, from `getNationalPrefix()` per region.
     *
     * @var array<string, string>
     */
    private const TRUNK_PREFIXES = [
        'AE' => '0', 'AF' => '0', 'AG' => '1', 'AI' => '1', 'AL' => '0', 'AM' => '0', 'AR' => '0',
        'AS' => '1', 'AT' => '0', 'AU' => '0', 'AX' => '0', 'AZ' => '0', 'BA' => '0', 'BB' => '1',
        'BD' => '0', 'BE' => '0', 'BG' => '0', 'BL' => '0', 'BM' => '1', 'BO' => '0', 'BR' => '0',
        'BS' => '1', 'BY' => '8', 'CA' => '1', 'CC' => '0', 'CD' => '0', 'CH' => '0', 'CN' => '0',
        'CO' => '0', 'CU' => '0', 'CX' => '0', 'DE' => '0', 'DM' => '1', 'DO' => '1', 'DZ' => '0',
        'EC' => '0', 'EG' => '0', 'EH' => '0', 'ER' => '0', 'ET' => '0', 'FI' => '0', 'FR' => '0',
        'GB' => '0', 'GD' => '1', 'GE' => '0', 'GF' => '0', 'GG' => '0', 'GH' => '0', 'GP' => '0',
        'GU' => '1', 'HR' => '0', 'HU' => '06', 'ID' => '0', 'IE' => '0', 'IL' => '0', 'IM' => '0',
        'IN' => '0', 'IQ' => '0', 'IR' => '0', 'JE' => '0', 'JM' => '1', 'JO' => '0', 'JP' => '0',
        'KE' => '0', 'KG' => '0', 'KH' => '0', 'KI' => '0', 'KN' => '1', 'KP' => '0', 'KR' => '0',
        'KY' => '1', 'KZ' => '8', 'LA' => '0', 'LB' => '0', 'LC' => '1', 'LI' => '0', 'LK' => '0',
        'LR' => '0', 'LT' => '0', 'LY' => '0', 'MA' => '0', 'MC' => '0', 'MD' => '0', 'ME' => '0',
        'MF' => '0', 'MG' => '0', 'MH' => '1', 'MK' => '0', 'MM' => '0', 'MN' => '0', 'MP' => '1',
        'MQ' => '0', 'MS' => '1', 'MW' => '0', 'MY' => '0', 'NA' => '0', 'NG' => '0', 'NL' => '0',
        'NP' => '0', 'NZ' => '0', 'PE' => '0', 'PH' => '0', 'PK' => '0', 'PM' => '0', 'PR' => '1',
        'PS' => '0', 'PY' => '0', 'RE' => '0', 'RO' => '0', 'RS' => '0', 'RU' => '8', 'RW' => '0',
        'SA' => '0', 'SD' => '0', 'SE' => '0', 'SI' => '0', 'SK' => '0', 'SL' => '0', 'SO' => '0',
        'SS' => '0', 'SX' => '1', 'SY' => '0', 'TC' => '1', 'TH' => '0', 'TM' => '8', 'TR' => '0',
        'TT' => '1', 'TW' => '0', 'TZ' => '0', 'UA' => '0', 'UG' => '0', 'US' => '1', 'UY' => '0',
        'VC' => '1', 'VE' => '0', 'VG' => '1', 'VI' => '1', 'VN' => '0', 'XK' => '0', 'YE' => '0',
        'YT' => '0', 'ZA' => '0', 'ZM' => '0', 'ZW' => '0',
    ];

    /**
     * The main region of each dialing code that several regions share: the one a number with that
     * code is shown as where neither the field's own country nor its `countryOrder` names another.
     *
     * @var array<int, string>
     */
    private const MAIN_REGIONS = [
        1 => 'US', 7 => 'RU', 39 => 'IT', 44 => 'GB', 47 => 'NO', 61 => 'AU',
        212 => 'MA', 262 => 'RE', 290 => 'SH', 358 => 'FI', 590 => 'GP', 599 => 'CW',
    ];

    /**
     * How many digits a national number has, per dialing code, where that count settles what a
     * first `8` means.
     *
     * Russia and Kazakhstan dial `8` first at home, and their numbers, all of ten digits, can begin
     * with an `8` themselves: ten digits typed without a prefix are the number, and eleven begin
     * with the digit dialed first. Belarus and Turkmenistan dial `8` first as well, and there a
     * first `8` is always read as that digit.
     *
     * @var array<int, int>
     */
    private const NATIONAL_LENGTHS = [7 => 10];

    /**
     * The dialing code for a region, or null when the table does not carry it.
     *
     * Case does not matter, so a form that stores `de` and one that stores `DE` both resolve. A
     * region the table does not name returns null rather than a guess — the component then draws
     * no code at all, which is honest, instead of a plus sign in front of nothing.
     */
    public static function for(string $country): ?int
    {
        return self::CODES[strtoupper(trim($country))] ?? null;
    }

    /**
     * Whether the table carries a region.
     *
     * Separate from `for()` on purpose: a caller asking "is this a country I can offer?" wants a
     * boolean, and writing `!== null` at every call site is where a `0`-versus-null slip starts.
     * No dialing code is 0, but the next reader has to prove that to themselves, and this method
     * means they do not.
     */
    public static function has(string $country): bool
    {
        return isset(self::CODES[strtoupper(trim($country))]);
    }

    /**
     * Every region the table carries, sorted by its code.
     *
     * The order is the table's, which is alphabetical by region code — not the order a picker
     * should show. A picker sorts by the country's name in the reader's language, with a
     * collator, because a byte-wise sort puts every accented name after Z. The country picker
     * recipe does exactly that, and this list is its input rather than its output.
     *
     * @return list<string>
     */
    public static function countries(): array
    {
        return array_keys(self::CODES);
    }

    /**
     * The whole table, region code to dialing code.
     *
     * @return array<string, int>
     */
    public static function all(): array
    {
        return self::CODES;
    }

    /**
     * The region's national trunk prefix, or null where it has none.
     *
     * Null and "no prefix" are the same answer here and mean something specific: a leading digit
     * in a number from this region is part of the number. That is not the same as "we do not
     * know", which this table never says — every supported region is either in it or deliberately
     * absent.
     */
    public static function trunkPrefix(string $country): ?string
    {
        return self::TRUNK_PREFIXES[strtoupper(trim($country))] ?? null;
    }

    /**
     * Assemble an E.164 value from a region and the digits somebody typed.
     *
     * This is the canonical version of the rule. The Alpine factory mirrors it so the field can
     * answer while the reader types, and a browser check holds the two against each other — two
     * copies of one rule drift, and the only defense is a test that runs both.
     *
     * What it does, and the list is deliberately short:
     *
     *   1. Everything that is not a digit is dropped. Readers type spaces, slashes, dashes and
     *      brackets, and none of them survive into E.164.
     *   2. Digits that start with `00`, the international prefix, name their own country, and the
     *      rest of this list runs for that country. On the North American plan `011` does too.
     *   3. A leading trunk prefix is removed where the region has one — see TRUNK_PREFIXES for
     *      why that is a lookup rather than "strip the zero". An `8` stays where it is part of the
     *      number: after a prefix dialed from abroad, and in Russia and Kazakhstan at the start of
     *      ten digits (`nationalLengths()`).
     *   4. The dialing code goes in front, behind a plus.
     *
     * What it does not do is decide whether the result is a real, reachable number. It cannot:
     * that needs per-region length and range data this package does not carry. A field that
     * silently calls a valid number invalid is worse than one that never claims to know, so this
     * returns a well-formed string and leaves the judgment to the application.
     *
     * Returns null when the region is unknown or nothing is left after the digits are taken —
     * an empty field binds nothing rather than a bare country code, which would look like an
     * answer and be a fragment.
     */
    public static function toE164(string $country, string $national): ?string
    {
        return self::assemble($country, $national, abroad: false);
    }

    /**
     * The rule of `toE164()`. `$abroad` says that the digits followed a prefix dialed from abroad, a
     * plus, `00` or `011`: the digit dialed first at home is dropped from them all the same, as in
     * `+44 (0)20 …`, unless it is the `8`, which there is part of the number.
     */
    private static function assemble(string $country, string $national, bool $abroad): ?string
    {
        $code = self::for($country);

        if ($code === null) {
            return null;
        }

        // Read in ASCII digits, whatever script the keyboard typed them in (TypedDigits).
        $digits = preg_replace('/\\D+/', '', TypedDigits::ascii($national)) ?? '';

        if ($digits === '') {
            return null;
        }

        // `00` is the international prefix most of the world dials, and no national number starts
        // with it, so a number typed with it names its own country as a plus does: `0043 1 234567`
        // in a field that stands on Germany is a number in Austria. The North American plan, the
        // regions with the code 1, dials abroad with `011`, and none of its national numbers starts
        // with a zero, so there that prefix names a country too. Either is read with the named
        // country's own trunk prefix, so `0043 (0)1 234567` comes out the same, and digits that
        // name no country bind nothing rather than a number in the wrong one.
        $international = match (true) {
            str_starts_with($digits, '00') => substr($digits, 2),
            $code === 1 && str_starts_with($digits, '011') => substr($digits, 3),
            default => null,
        };

        if ($international !== null) {
            $parts = self::split('+'.$international, $country);

            return $parts === null ? null : self::assemble($parts['country'], $parts['national'], abroad: true);
        }

        $trunk = self::trunkPrefix($country);
        // A first `8` is part of the number after a prefix dialed from abroad, and where every number
        // has the same count of digits and these are that many.
        $partOfNumber = $trunk === '8' && ($abroad || strlen($digits) === (self::NATIONAL_LENGTHS[$code] ?? null));

        if ($trunk !== null && ! $partOfNumber && str_starts_with($digits, $trunk)) {
            $digits = substr($digits, strlen($trunk));
        }

        return $digits === '' ? null : '+'.$code.$digits;
    }

    /**
     * The main region of each dialing code that several regions share.
     *
     * The phone field hands these to its script, so both sides show the same country for a number.
     *
     * @internal Called from the phone view; not a developer-facing API.
     *
     * @return array<int, string>
     */
    public static function mainRegions(): array
    {
        return self::MAIN_REGIONS;
    }

    /**
     * How many digits a national number has, per dialing code, where that count settles what a
     * first `8` means. Empty for every other code.
     *
     * @internal Called from the phone view; not a developer-facing API.
     *
     * @return array<int, int>
     */
    public static function nationalLengths(): array
    {
        return self::NATIONAL_LENGTHS;
    }

    /**
     * The digits a phone field shows for a number split off an E.164 value, chosen so that
     * assembling them gives that value again.
     *
     * Where a region dials `8` first and its number begins with an `8`, as Saint Petersburg's
     * `+7 812 …` does, the field holds that digit in front: `8812 …`. A number one digit short of a
     * region's count would become a whole one with it, so it is shown as written from abroad.
     * Any other number is shown as it is.
     *
     * @internal Called from the phone view; not a developer-facing API.
     */
    public static function shownNumber(string $country, string $national): string
    {
        if (self::trunkPrefix($country) !== '8' || ! str_starts_with($national, '8')) {
            return $national;
        }

        $code = (int) self::for($country);

        return strlen($national) + 1 === (self::NATIONAL_LENGTHS[$code] ?? null) ? '+'.$code.$national : '8'.$national;
    }

    /**
     * An E.164 value split into the region it belongs to and the digits after its dialing code,
     * the way the phone field shows a stored number: `+4915123456789` is Germany and
     * `15123456789`.
     *
     * Dialing codes are one to three digits and several regions share one — the United States,
     * Canada and the Caribbean are all 1 — so the longest code that matches wins, and among the
     * regions sharing it the first of these that is one of them: `$prefer`, the regions of
     * `$order` in their order, the main region of the code (`mainRegions()`), and the first of
     * `$among`. `$among` narrows the regions considered, in its order; null considers every region
     * this table carries. The field's script splits a value the same way when it starts.
     *
     * Null when the value does not start with a plus, or when no region has its dialing code.
     *
     * @param  list<string>|null  $among
     * @param  list<string>  $order
     * @return array{country: string, national: string}|null
     */
    public static function split(string $value, ?string $prefer = null, ?array $among = null, array $order = []): ?array
    {
        $value = TypedDigits::ascii($value);

        if (! str_starts_with($value, '+')) {
            return null;
        }

        $digits = preg_replace('/\\D+/', '', $value) ?? '';
        $prefer = $prefer === null ? null : strtoupper(trim($prefer));
        $order = array_map(static fn (string $region): string => strtoupper(trim($region)), $order);
        $regions = $among === null
            ? array_keys(self::CODES)
            : array_values(array_filter(
                array_map(static fn (string $region): string => strtoupper(trim($region)), $among),
                static fn (string $region): bool => isset(self::CODES[$region])
            ));

        for ($length = 3; $length >= 1; $length--) {
            if (strlen($digits) < $length) {
                continue;
            }

            $code = substr($digits, 0, $length);
            $matching = array_values(array_filter($regions, static fn (string $region): bool => (string) self::CODES[$region] === $code));

            if ($matching !== []) {
                $preferred = [$prefer, ...$order, self::MAIN_REGIONS[(int) $code] ?? null];

                return [
                    'country' => array_find($preferred, static fn (?string $region): bool => in_array($region, $matching, true)) ?? $matching[0],
                    'national' => substr($digits, $length),
                ];
            }
        }

        return null;
    }

    /**
     * The E.164 value a phone field sent, whether its script ran or not.
     *
     * With its script the field sends E.164 under its name, or the text in the box where no number
     * can be made of it, and either comes back as it was sent. Without its script the field cannot
     * assemble one, so it sends the two parts under the same name: the country it stood on as
     * `name[country]` and the number as typed as `name[number]`. They are read the way the field
     * reads them while somebody types: a number with a plus before its first digit, or with `00`
     * (`011` on the North American plan), names its own country, and any other number is one of the
     * country beside it.
     *
     * Null for an empty field, and for parts no number can be made of.
     *
     * @param  string|array<array-key, mixed>|null  $submitted  what the request holds under the field's name
     */
    public static function fromField(string|array|null $submitted): ?string
    {
        if (! is_array($submitted)) {
            $submitted = trim((string) $submitted);

            return $submitted === '' ? null : $submitted;
        }

        $country = is_string($submitted['country'] ?? null) ? $submitted['country'] : '';
        $number = is_string($submitted['number'] ?? null) ? TypedDigits::ascii($submitted['number']) : '';

        // A plus before the first digit names the country, whatever stands in front of it: the
        // brackets of `(+49) 151 …`, a `tel:`, or the marks of a text direction around a number.
        if (preg_match('/^[^\d+]*\+/', $number, $match) === 1) {
            $parts = self::split('+'.substr($number, strlen($match[0])), $country);

            return $parts === null ? null : self::assemble($parts['country'], $parts['national'], abroad: true);
        }

        return self::toE164($country, $number);
    }
}
