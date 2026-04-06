<?php
/**
 * FakeMemberCountryHelper v1.0
 * Länderspezifische Daten für realistische Fake Community Members
 */
namespace Glulando\Services;

class FakeMemberCountryHelper
{
    /** Verfügbare Länder mit Flag-Emoji + Label */
    public static function countries(): array
    {
        return [
            'DE' => ['flag' => "\u{1F1E9}\u{1F1EA}", 'label' => 'Deutschland', 'lang' => 'de'],
            'AT' => ['flag' => "\u{1F1E6}\u{1F1F9}", 'label' => "\u{00D6}sterreich", 'lang' => 'de'],
            'CH' => ['flag' => "\u{1F1E8}\u{1F1ED}", 'label' => 'Schweiz', 'lang' => 'de'],
            'US' => ['flag' => "\u{1F1FA}\u{1F1F8}", 'label' => 'USA', 'lang' => 'en'],
            'UK' => ['flag' => "\u{1F1EC}\u{1F1E7}", 'label' => 'United Kingdom', 'lang' => 'en'],
            'IN' => ['flag' => "\u{1F1EE}\u{1F1F3}", 'label' => 'India', 'lang' => 'en'],
            'AU' => ['flag' => "\u{1F1E6}\u{1F1FA}", 'label' => 'Australia', 'lang' => 'en'],
            'CA' => ['flag' => "\u{1F1E8}\u{1F1E6}", 'label' => 'Canada', 'lang' => 'en'],
            'BR' => ['flag' => "\u{1F1E7}\u{1F1F7}", 'label' => 'Brasil', 'lang' => 'pt'],
            'PH' => ['flag' => "\u{1F1F5}\u{1F1ED}", 'label' => 'Philippines', 'lang' => 'en'],
            'NG' => ['flag' => "\u{1F1F3}\u{1F1EC}", 'label' => 'Nigeria', 'lang' => 'en'],
            'ZA' => ['flag' => "\u{1F1FF}\u{1F1E6}", 'label' => 'South Africa', 'lang' => 'en'],
            'MX' => ['flag' => "\u{1F1F2}\u{1F1FD}", 'label' => 'M\u{00E9}xico', 'lang' => 'es'],
            'ES' => ['flag' => "\u{1F1EA}\u{1F1F8}", 'label' => 'Espa\u{00F1}a', 'lang' => 'es'],
            'FR' => ['flag' => "\u{1F1EB}\u{1F1F7}", 'label' => 'France', 'lang' => 'fr'],
            'IT' => ['flag' => "\u{1F1EE}\u{1F1F9}", 'label' => 'Italia', 'lang' => 'it'],
            'JP' => ['flag' => "\u{1F1EF}\u{1F1F5}", 'label' => 'Japan', 'lang' => 'ja'],
            'KR' => ['flag' => "\u{1F1F0}\u{1F1F7}", 'label' => 'South Korea', 'lang' => 'ko'],
            'AE' => ['flag' => "\u{1F1E6}\u{1F1EA}", 'label' => 'UAE', 'lang' => 'en'],
            'ID' => ['flag' => "\u{1F1EE}\u{1F1E9}", 'label' => 'Indonesia', 'lang' => 'id'],
        ];
    }

    /** Liefert den länderspezifischen Prompt-Block */
    public static function buildPrompt(string $country, int $count, string $topics, array $existingNames): string
    {
        $c = self::countries()[$country] ?? self::countries()['US'];
        $lang = $c['lang'];
        $label = $c['label'];
        $existing = implode(', ', array_slice($existingNames, 0, 50));

        $culturalBlock = self::getCulturalBlock($country);
        $langInstruction = self::getLangInstruction($lang);

        return "Du generierst realistische Community-Mitglieder-Profile aus {$label}. Antworte NUR mit JSON-Array.\n"
            . "Community-Themen: {$topics}\n"
            . "Bereits vorhanden (NICHT wiederholen): {$existing}\n"
            . "Persona-Typen: motivator, questioner, expert, newbie, storyteller, challenger\n\n"
            . "LAND: {$label} ({$country})\n"
            . $culturalBlock . "\n"
            . $langInstruction . "\n\n"
            . "Generiere {$count} Profile. Jedes Profil:\n"
            . '{"name":"Landesueblicher Vor- und Nachname","persona":"typ","gender":"male|female","bio":"1-2 Saetze wie ein echter Mensch aus ' . $label . ' es schreiben wuerde","writing_style":"KONKRETE Schreibgewohnheit passend zur Kultur","interests":"kommagetrennt, kulturell passend","activity":"low|medium|high","time":"morning|afternoon|evening|mixed"}' . "\n\n"
            . "WICHTIG: Jeder EINZIGARTIGER writing_style! Ca. 50/50 Geschlecht. Keine Duplikate. BIO klingt nach echtem Menschen, nicht nach LinkedIn. Namen MUESSEN typisch fuer {$label} sein.";
    }

    private static function getLangInstruction(string $lang): string
    {
        return match ($lang) {
            'de' => "SPRACHE: Alle Bios und writing_styles auf Deutsch. Umgangssprache erlaubt.",
            'pt' => "SPRACHE: Bios und writing_styles auf Portugiesisch (BR). Gírias erlaubt.",
            'es' => "SPRACHE: Bios und writing_styles auf Spanisch. Modismos erlaubt.",
            'fr' => "SPRACHE: Bios und writing_styles auf Französisch. Argot/verlan erlaubt.",
            'it' => "SPRACHE: Bios und writing_styles auf Italienisch.",
            'ja' => "SPRACHE: Bios auf Japanisch (casual). Writing_style-Beschreibung auf Englisch.",
            'ko' => "SPRACHE: Bios auf Koreanisch (casual). Writing_style-Beschreibung auf Englisch.",
            'id' => "SPRACHE: Bios und writing_styles auf Bahasa Indonesia.",
            default => "SPRACHE: Bios und writing_styles auf Englisch. Landesspezifischer Slang erwuenscht.",
        };
    }

    private static function getCulturalBlock(string $country): string
    {
        return match ($country) {
            'DE' => "KULTUR: Deutsche Namen (Thomas Mueller, Sabine Krause, etc.). Direkte Kommunikation. Einige nutzen Dialekt-Einsprengsel (bayerisch, norddeutsch, berlinerisch). Manche schreiben eher foermlich, andere sehr locker. Typische Interessen: Wandern, Fussball, Kochen, Garten, Technik, Nachhaltigkeit.",
            'AT' => "KULTUR: Oesterreichische Namen und Ausdruecke (Servus, leiwand, Schmäh). Wienerisch/Steirisch Einfluss. Typische Interessen: Skifahren, Heurigen, Kultur, Berge, Kaffeehaus.",
            'CH' => "KULTUR: Schweizer Namen. Manche schreiben Schweizerdeutsch-Einfluss (isch, hät, gsi). Höflicher Ton. Typische Interessen: Bergsport, Schokolade, Uhren, Finanzen, Mehrsprachigkeit.",
            'US' => "KULTUR: Diverse amerikanische Namen (alle Ethnien: Hispanic, African-American, Asian-American, European-American). Casual tone, lots of abbreviations (lol, tbh, ngl, fr). Some use Southern drawl in text, others NYC direct. Typical interests: sports, side hustles, fitness, tech, Netflix, road trips. Writing styles vary: Gen-Z slang vs professional millennials vs laid-back boomers.",
            'UK' => "KULTUR: British names. Dry humor, understatement, 'brilliant', 'rubbish', 'proper', 'cheeky'. Mix of formal and casual. Regional: Cockney, Northern, Scottish influence. Interests: football, pub culture, gardening, baking, travel, DIY.",
            'IN' => "KULTUR: Indian names from different regions (North: Sharma, Gupta, Singh; South: Krishnan, Nair, Reddy; West: Patel, Desai; East: Banerjee, Das). English mixed with Hindi/regional phrases (yaar, accha, bhai, ji). Very encouraging and community-oriented. 'Kindly', 'please do the needful' for formal types. Gen-Z Indians very casual with 'bruh', 'ngl'. Interests: cricket, Bollywood, tech careers, family, festivals, chai, startups.",
            'AU' => "KULTUR: Aussie names. Heavy slang: 'arvo', 'reckon', 'heaps', 'mate', 'no worries', 'bloody'. Very casual, self-deprecating humor. Interests: surfing, BBQ, AFL/NRL, travel, outdoors, craft beer.",
            'CA' => "KULTUR: Canadian names (English + French-Canadian). Polite, 'sorry', 'eh'. Mix of US-style casual with British spelling. Some French-Canadian speakers. Interests: hockey, nature, poutine, camping, diversity, maple syrup jokes.",
            'BR' => "KULTUR: Brazilian names (Silva, Santos, Oliveira, Souza). Portuguese with gírias: 'mano', 'tlgd', 'kkk' (laughter), 'pse'. Very warm, enthusiastic, lots of emojis. Interests: futebol, churrasco, praia, novelas, carnaval, música.",
            'PH' => "KULTUR: Filipino names (Santos, Cruz, Reyes, Garcia). English-Tagalog code-switching ('po', 'naman', 'lang', 'ba'). Very supportive and positive. 'God bless', 'manifesting'. Interests: K-pop, basketball, food, BPO/tech, family, karaoke.",
            'NG' => "KULTUR: Nigerian names (Adebayo, Okafor, Ibrahim, Eze). Pidgin English mixed in ('how far', 'e no easy', 'wahala'). Very entrepreneurial mindset, hustler culture. Interests: Afrobeats, Nollywood, tech/fintech, jollof rice debate, fashion, faith.",
            'ZA' => "KULTUR: South African names (diverse: Zulu, Afrikaans, English). Slang: 'shame' (sympathy), 'braai', 'lekker', 'now now', 'just now'. Mix of cultures. Interests: rugby, braai, wildlife, music, entrepreneurship.",
            'MX' => "KULTUR: Mexican names. Spanish with modismos: 'neta', 'chido', 'onda', 'wey/güey'. Warm, family-oriented. Interests: fútbol, tacos, familia, música, emprendimiento.",
            'ES' => "KULTUR: Spanish names. Castilian Spanish. 'tío/tía', 'mola', 'quedamos'. Interests: fútbol, tapas, siesta culture jokes, travel, fiesta.",
            'FR' => "KULTUR: French names. French with verlan/argot: 'grave', 'ouf', 'c'est chanmé'. Opinions strongly expressed. Interests: gastronomie, cinéma, philosophie, fashion, travel.",
            'IT' => "KULTUR: Italian names. Italian with expressions: 'dai', 'boh', 'ma figurati', 'che bello'. Passionate communication. Interests: calcio, cucina, moda, arte, famiglia.",
            'JP' => "KULTUR: Japanese names (family name first in formal). Polite but casual online. Kaomoji: (^_^) (T_T). Short sentences. Interests: anime, gaming, food, travel, tech, onsen.",
            'KR' => "KULTUR: Korean names (Kim, Lee, Park + given name). Mix of formal/informal Korean online. Cute expressions. Interests: K-drama, gaming, skincare, food, K-pop, tech.",
            'AE' => "KULTUR: Mix of Emirati + expat names (Arab, Indian, Filipino, Western). English dominant online. Interests: luxury, travel, business, food, fitness, tech startups.",
            'ID' => "KULTUR: Indonesian names (Javanese, Sundanese, Balinese origins). Bahasa Indonesia, casual: 'wkwk' (laughter), 'gak', 'banget', 'dong'. Interests: food, travel, tech, social media, family, motor culture.",
            default => "KULTUR: Typische Namen und Kommunikationsstile des Landes. Lokaler Slang und Umgangssprache erwuenscht.",
        };
    }

    /** Weibliche Vornamen pro Land für Gender-Erkennung */
    public static function femaleNames(string $country): array
    {
        $base = ['anna','clara','ella','emma','julia','laura','lisa','marie','nina','sara','sophie','mia','hannah','lea'];
        $extra = match ($country) {
            'DE','AT','CH' => ['klara','lena','johanna','katharina','stefanie','sandra','petra','monika','birgit','susanne','claudia'],
            'US','CA' => ['jessica','ashley','brittany','jennifer','stephanie','madison','taylor','olivia','ava','isabella','chloe','emily'],
            'UK' => ['charlotte','amelia','poppy','isla','daisy','florence','freya','ruby','grace','lucy','phoebe'],
            'IN' => ['priya','ananya','sneha','pooja','neha','kavitha','divya','meera','aisha','lakshmi','deepa','rani','sita'],
            'AU' => ['matilda','willow','harper','chloe','zoe','ruby','sienna','grace','evie','indie'],
            'BR' => ['maria','ana','juliana','fernanda','camila','leticia','beatriz','larissa','gabriela','rafaela'],
            'PH' => ['maria','joy','grace','rose','angel','mae','lyn','princess','faith','hope','divine'],
            'NG' => ['chioma','ngozi','amina','fatima','blessing','favour','mercy','precious','ada','nneka'],
            'ZA' => ['thandiwe','lerato','naledi','zandile','palesa','nomsa','amahle','lindiwe'],
            'MX','ES' => ['guadalupe','valentina','sofia','isabella','camila','ximena','mariana','lucia','carmen','pilar'],
            'FR' => ['camille','manon','chloe','lea','jade','louise','alice','lina','emma','ines'],
            'IT' => ['giulia','francesca','valentina','alessia','chiara','elena','beatrice','aurora','sara','alice'],
            'JP' => ['yuki','sakura','hana','aoi','mei','rin','mio','haruka','saki','nao','yui','akari'],
            'KR' => ['jiyeon','minji','soyeon','eunji','hyejin','yuna','seoyeon','jiwon','sumin','heejin'],
            'AE' => ['fatima','aisha','maryam','noura','hessa','latifa','sheikha','priya','maria','grace'],
            'ID' => ['siti','putri','dewi','sri','rani','ayu','wulan','dian','ratna','indah'],
            default => [],
        };
        return array_merge($base, $extra);
    }

    /** Language code für DB */
    public static function getLanguage(string $country): string
    {
        return self::countries()[$country]['lang'] ?? 'en';
    }
}
