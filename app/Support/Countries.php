<?php
declare(strict_types=1);

namespace App\Support;

final class Countries
{
    /** @var array<string,array{en:string,ar:string}>|null */
    private static ?array $data = null;

    /** @return array<string,array{en:string,ar:string}> */
    public static function all(): array
    {
        if (self::$data !== null) {
            return self::$data;
        }
        self::$data = [
            'AF' => ['en' => 'Afghanistan', 'ar' => 'أفغانستان'],
            'AL' => ['en' => 'Albania', 'ar' => 'ألبانيا'],
            'DZ' => ['en' => 'Algeria', 'ar' => 'الجزائر'],
            'AR' => ['en' => 'Argentina', 'ar' => 'الأرجنتين'],
            'AM' => ['en' => 'Armenia', 'ar' => 'أرمينيا'],
            'AU' => ['en' => 'Australia', 'ar' => 'أستراليا'],
            'AT' => ['en' => 'Austria', 'ar' => 'النمسا'],
            'AZ' => ['en' => 'Azerbaijan', 'ar' => 'أذربيجان'],
            'BH' => ['en' => 'Bahrain', 'ar' => 'البحرين'],
            'BD' => ['en' => 'Bangladesh', 'ar' => 'بنغلاديش'],
            'BY' => ['en' => 'Belarus', 'ar' => 'بيلاروسيا'],
            'BE' => ['en' => 'Belgium', 'ar' => 'بلجيكا'],
            'BO' => ['en' => 'Bolivia', 'ar' => 'بوليفيا'],
            'BA' => ['en' => 'Bosnia and Herzegovina', 'ar' => 'البوسنة والهرسك'],
            'BR' => ['en' => 'Brazil', 'ar' => 'البرازيل'],
            'BG' => ['en' => 'Bulgaria', 'ar' => 'بلغاريا'],
            'KH' => ['en' => 'Cambodia', 'ar' => 'كمبوديا'],
            'CM' => ['en' => 'Cameroon', 'ar' => 'الكاميرون'],
            'CA' => ['en' => 'Canada', 'ar' => 'كندا'],
            'CL' => ['en' => 'Chile', 'ar' => 'تشيلي'],
            'CN' => ['en' => 'China', 'ar' => 'الصين'],
            'CO' => ['en' => 'Colombia', 'ar' => 'كولومبيا'],
            'CR' => ['en' => 'Costa Rica', 'ar' => 'كوستاريكا'],
            'HR' => ['en' => 'Croatia', 'ar' => 'كرواتيا'],
            'CY' => ['en' => 'Cyprus', 'ar' => 'قبرص'],
            'CZ' => ['en' => 'Czechia', 'ar' => 'التشيك'],
            'DK' => ['en' => 'Denmark', 'ar' => 'الدنمارك'],
            'DO' => ['en' => 'Dominican Republic', 'ar' => 'جمهورية الدومينيكان'],
            'EC' => ['en' => 'Ecuador', 'ar' => 'الإكوادور'],
            'EG' => ['en' => 'Egypt', 'ar' => 'مصر'],
            'EE' => ['en' => 'Estonia', 'ar' => 'إستونيا'],
            'ET' => ['en' => 'Ethiopia', 'ar' => 'إثيوبيا'],
            'FI' => ['en' => 'Finland', 'ar' => 'فنلندا'],
            'FR' => ['en' => 'France', 'ar' => 'فرنسا'],
            'GE' => ['en' => 'Georgia', 'ar' => 'جورجيا'],
            'DE' => ['en' => 'Germany', 'ar' => 'ألمانيا'],
            'GH' => ['en' => 'Ghana', 'ar' => 'غانا'],
            'GR' => ['en' => 'Greece', 'ar' => 'اليونان'],
            'GT' => ['en' => 'Guatemala', 'ar' => 'غواتيمالا'],
            'HK' => ['en' => 'Hong Kong', 'ar' => 'هونغ كونغ'],
            'HU' => ['en' => 'Hungary', 'ar' => 'المجر'],
            'IS' => ['en' => 'Iceland', 'ar' => 'آيسلندا'],
            'IN' => ['en' => 'India', 'ar' => 'الهند'],
            'ID' => ['en' => 'Indonesia', 'ar' => 'إندونيسيا'],
            'IR' => ['en' => 'Iran', 'ar' => 'إيران'],
            'IQ' => ['en' => 'Iraq', 'ar' => 'العراق'],
            'IE' => ['en' => 'Ireland', 'ar' => 'أيرلندا'],
            'IL' => ['en' => 'Israel', 'ar' => 'إسرائيل'],
            'IT' => ['en' => 'Italy', 'ar' => 'إيطاليا'],
            'JP' => ['en' => 'Japan', 'ar' => 'اليابان'],
            'JO' => ['en' => 'Jordan', 'ar' => 'الأردن'],
            'KZ' => ['en' => 'Kazakhstan', 'ar' => 'كازاخستان'],
            'KE' => ['en' => 'Kenya', 'ar' => 'كينيا'],
            'KW' => ['en' => 'Kuwait', 'ar' => 'الكويت'],
            'KG' => ['en' => 'Kyrgyzstan', 'ar' => 'قيرغيزستان'],
            'LV' => ['en' => 'Latvia', 'ar' => 'لاتفيا'],
            'LB' => ['en' => 'Lebanon', 'ar' => 'لبنان'],
            'LY' => ['en' => 'Libya', 'ar' => 'ليبيا'],
            'LT' => ['en' => 'Lithuania', 'ar' => 'ليتوانيا'],
            'LU' => ['en' => 'Luxembourg', 'ar' => 'لوكسمبورغ'],
            'MY' => ['en' => 'Malaysia', 'ar' => 'ماليزيا'],
            'MV' => ['en' => 'Maldives', 'ar' => 'المالديف'],
            'MT' => ['en' => 'Malta', 'ar' => 'مالطا'],
            'MX' => ['en' => 'Mexico', 'ar' => 'المكسيك'],
            'MD' => ['en' => 'Moldova', 'ar' => 'مولدوفا'],
            'MN' => ['en' => 'Mongolia', 'ar' => 'منغوليا'],
            'ME' => ['en' => 'Montenegro', 'ar' => 'الجبل الأسود'],
            'MA' => ['en' => 'Morocco', 'ar' => 'المغرب'],
            'MM' => ['en' => 'Myanmar', 'ar' => 'ميانمار'],
            'NP' => ['en' => 'Nepal', 'ar' => 'نيبال'],
            'NL' => ['en' => 'Netherlands', 'ar' => 'هولندا'],
            'NZ' => ['en' => 'New Zealand', 'ar' => 'نيوزيلندا'],
            'NG' => ['en' => 'Nigeria', 'ar' => 'نيجيريا'],
            'MK' => ['en' => 'North Macedonia', 'ar' => 'مقدونيا الشمالية'],
            'NO' => ['en' => 'Norway', 'ar' => 'النرويج'],
            'OM' => ['en' => 'Oman', 'ar' => 'عمان'],
            'PK' => ['en' => 'Pakistan', 'ar' => 'باكستان'],
            'PS' => ['en' => 'Palestine', 'ar' => 'فلسطين'],
            'PA' => ['en' => 'Panama', 'ar' => 'بنما'],
            'PY' => ['en' => 'Paraguay', 'ar' => 'باراغواي'],
            'PE' => ['en' => 'Peru', 'ar' => 'بيرو'],
            'PH' => ['en' => 'Philippines', 'ar' => 'الفلبين'],
            'PL' => ['en' => 'Poland', 'ar' => 'بولندا'],
            'PT' => ['en' => 'Portugal', 'ar' => 'البرتغال'],
            'QA' => ['en' => 'Qatar', 'ar' => 'قطر'],
            'RO' => ['en' => 'Romania', 'ar' => 'رومانيا'],
            'RU' => ['en' => 'Russia', 'ar' => 'روسيا'],
            'RW' => ['en' => 'Rwanda', 'ar' => 'رواندا'],
            'SA' => ['en' => 'Saudi Arabia', 'ar' => 'السعودية'],
            'SN' => ['en' => 'Senegal', 'ar' => 'السنغال'],
            'RS' => ['en' => 'Serbia', 'ar' => 'صربيا'],
            'SG' => ['en' => 'Singapore', 'ar' => 'سنغافورة'],
            'SK' => ['en' => 'Slovakia', 'ar' => 'سلوفاكيا'],
            'SI' => ['en' => 'Slovenia', 'ar' => 'سلوفينيا'],
            'SO' => ['en' => 'Somalia', 'ar' => 'الصومال'],
            'ZA' => ['en' => 'South Africa', 'ar' => 'جنوب أفريقيا'],
            'KR' => ['en' => 'South Korea', 'ar' => 'كوريا الجنوبية'],
            'ES' => ['en' => 'Spain', 'ar' => 'إسبانيا'],
            'LK' => ['en' => 'Sri Lanka', 'ar' => 'سريلانكا'],
            'SD' => ['en' => 'Sudan', 'ar' => 'السودان'],
            'SE' => ['en' => 'Sweden', 'ar' => 'السويد'],
            'CH' => ['en' => 'Switzerland', 'ar' => 'سويسرا'],
            'SY' => ['en' => 'Syria', 'ar' => 'سوريا'],
            'TW' => ['en' => 'Taiwan', 'ar' => 'تايوان'],
            'TZ' => ['en' => 'Tanzania', 'ar' => 'تنزانيا'],
            'TH' => ['en' => 'Thailand', 'ar' => 'تايلاند'],
            'TN' => ['en' => 'Tunisia', 'ar' => 'تونس'],
            'TR' => ['en' => 'Turkey', 'ar' => 'تركيا'],
            'UG' => ['en' => 'Uganda', 'ar' => 'أوغندا'],
            'UA' => ['en' => 'Ukraine', 'ar' => 'أوكرانيا'],
            'AE' => ['en' => 'United Arab Emirates', 'ar' => 'الإمارات العربية المتحدة'],
            'GB' => ['en' => 'United Kingdom', 'ar' => 'المملكة المتحدة'],
            'US' => ['en' => 'United States', 'ar' => 'الولايات المتحدة'],
            'UY' => ['en' => 'Uruguay', 'ar' => 'أوروغواي'],
            'UZ' => ['en' => 'Uzbekistan', 'ar' => 'أوزبكستان'],
            'VE' => ['en' => 'Venezuela', 'ar' => 'فنزويلا'],
            'VN' => ['en' => 'Vietnam', 'ar' => 'فيتنام'],
            'YE' => ['en' => 'Yemen', 'ar' => 'اليمن'],
            'ZM' => ['en' => 'Zambia', 'ar' => 'زامبيا'],
            'ZW' => ['en' => 'Zimbabwe', 'ar' => 'زيمبابوي'],
        ];
        return self::$data;
    }

    public static function name(?string $code, string $locale = 'en'): string
    {
        if (!$code) {
            return '—';
        }
        $code = strtoupper($code);
        $row = self::all()[$code] ?? null;
        if ($row === null) {
            return $code;
        }
        return $locale === 'ar' ? $row['ar'] : $row['en'];
    }

    public static function codeFromName(string $name): ?string
    {
        $needle = mb_strtolower(trim($name));
        if ($needle === '') {
            return null;
        }
        $all = self::all();
        $upper = strtoupper($needle);
        if (isset($all[$upper])) {
            return $upper;
        }
        foreach ($all as $code => $row) {
            if (mb_strtolower($row['en']) === $needle || mb_strtolower($row['ar']) === $needle) {
                return $code;
            }
        }
        foreach (self::aliases() as $alias => $code) {
            if (mb_strtolower($alias) === $needle) {
                return $code;
            }
        }
        return null;
    }

    /** @return array<string,string> alias => ISO code */
    public static function aliases(): array
    {
        return [
            'usa' => 'US', 'u.s.' => 'US', 'u.s.a.' => 'US', 'united states of america' => 'US', 'america' => 'US',
            'uk' => 'GB', 'u.k.' => 'GB', 'great britain' => 'GB', 'britain' => 'GB', 'england' => 'GB', 'scotland' => 'GB', 'wales' => 'GB',
            'uae' => 'AE', 'emirates' => 'AE', 'ksa' => 'SA', 'kingdom of saudi arabia' => 'SA',
            'south korea' => 'KR', 'korea' => 'KR', 'republic of korea' => 'KR',
            'czech republic' => 'CZ', 'holland' => 'NL', 'the netherlands' => 'NL',
            'russian federation' => 'RU', 'viet nam' => 'VN', 'turkiye' => 'TR',
            'ivory coast' => 'CI', 'cote d ivoire' => 'CI',
        ];
    }

    /** Countries commonly referenced by remote-job eligibility clauses. */
    public static function groups(): array
    {
        return [
            'EU' => ['AT','BE','BG','HR','CY','CZ','DK','EE','FI','FR','DE','GR','HU','IE','IT','LV','LT','LU','MT','NL','PL','PT','RO','SK','SI','ES','SE'],
            'EEA' => ['AT','BE','BG','HR','CY','CZ','DK','EE','FI','FR','DE','GR','HU','IE','IT','LV','LT','LU','MT','NL','PL','PT','RO','SK','SI','ES','SE','IS','LI','NO'],
            'UK' => ['GB'],
            'US' => ['US'],
            'CANADA' => ['CA'],
            'AUSTRALIA' => ['AU','NZ'],
            'GCC' => ['AE','SA','QA','KW','BH','OM'],
            'MENA' => ['AE','SA','QA','KW','BH','OM','JO','LB','EG','MA','TN','DZ','LY','IQ','PS','SY','YE','SD'],
            'NORTH_AMERICA' => ['US','CA','MX'],
            'LATAM' => ['MX','BR','AR','CL','CO','PE','EC','UY','PY','BO','VE','CR','PA','GT','DO'],
        ];
    }
}
