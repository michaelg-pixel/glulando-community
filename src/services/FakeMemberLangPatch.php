<?php
/**
 * FakeMemberLangPatch v2.0 — Country-Aware Fake Member Engine
 * Steuert Sprache, Kultur, Zeitzonen, Engagement-Muster pro Land.
 * Wird direkt von FakeMemberCronService + FakeMemberImageService aufgerufen.
 */
namespace Glulando\Services;

class FakeMemberLangPatch
{
    private static array $TZ = ['DE'=>'Europe/Berlin','AT'=>'Europe/Vienna','CH'=>'Europe/Zurich','US'=>'America/New_York','UK'=>'Europe/London','IN'=>'Asia/Kolkata','AU'=>'Australia/Sydney','CA'=>'America/Toronto','BR'=>'America/Sao_Paulo','PH'=>'Asia/Manila','NG'=>'Africa/Lagos','ZA'=>'Africa/Johannesburg','MX'=>'America/Mexico_City','ES'=>'Europe/Madrid','FR'=>'Europe/Paris','IT'=>'Europe/Rome','JP'=>'Asia/Tokyo','KR'=>'Asia/Seoul','AE'=>'Asia/Dubai','ID'=>'Asia/Jakarta'];

    public static function getTimezone(string $c): string { return self::$TZ[$c] ?? 'UTC'; }

    /** Ist der Member gerade in seiner Zeitzone aktiv? */
    public static function isInTimeWindow(object $m): bool
    {
        $tz = self::getTimezone($m->country ?? 'DE');
        try { $localH = (int)(new \DateTime('now', new \DateTimeZone($tz)))->format('H'); }
        catch (\Throwable $e) { $localH = (int)date('H'); }
        return match ($m->preferred_time ?? 'mixed') {
            'morning' => $localH >= 7 && $localH <= 11,
            'afternoon' => $localH >= 12 && $localH <= 17,
            'evening' => $localH >= 18 && $localH <= 22,
            default => $localH >= 7 && $localH <= 22,
        };
    }

    /** Country-aware Persona-Prompt */
    public static function buildPersonaPrompt(object $m): string
    {
        $c = $m->country ?? 'DE';
        $lang = $m->language ?? 'de';
        $isDE = in_array($c, ['DE','AT','CH']);

        $persona = match ($m->persona_type) {
            'motivator'   => $isDE ? 'Du motivierst andere ehrlich.' : 'You genuinely motivate others.',
            'questioner'  => $isDE ? 'Du stellst durchdachte Fragen.' : 'You ask thoughtful questions.',
            'expert'      => $isDE ? 'Du teilst Fachwissen konkret.' : 'You share concrete expertise.',
            'newbie'      => $isDE ? 'Du bist neu und enthusiastisch.' : 'You are new and enthusiastic.',
            'storyteller' => $isDE ? 'Du erzaehlst persoenliche Geschichten.' : 'You tell personal stories.',
            'challenger'  => $isDE ? 'Du hinterfragst respektvoll.' : 'You respectfully challenge ideas.',
            default       => $isDE ? 'Du bist ein aktives Community-Mitglied.' : 'You are an active community member.',
        };

        $cultural = self::culturalPersonality($c);
        $imp = self::imperfectionHint($c);
        $langInst = self::languageInstruction($c, $lang);

        if ($isDE) {
            return "Du bist {$m->display_name}, ein ECHTES Community-Mitglied.\nPERSONA: {$persona}\nBIO: {$m->bio}\nINTERESSEN: {$m->interests}"
                . (!empty($m->writing_style) ? "\nSCHREIBSTIL: {$m->writing_style}" : '')
                . "\nMENSCHLICH: {$imp}"
                . "\n{$cultural}"
                . "\nWICHTIG: Echter Mensch. Keine Floskeln. Kein 'Hey [Name]!' am Anfang. Kein 'Danke fuers Teilen'. Kein 'Toller Beitrag'.";
        }

        return "You are {$m->display_name}, a REAL community member from " . self::countryName($c) . ".\nPERSONA: {$persona}\nBIO: {$m->bio}\nINTERESTS: {$m->interests}"
            . (!empty($m->writing_style) ? "\nWRITING STYLE: {$m->writing_style}" : '')
            . "\nAUTHENTIC: {$imp}"
            . "\n{$cultural}"
            . "\n{$langInst}"
            . "\nIMPORTANT: Real person. No cliches. No 'Hey [Name]!' at start. No 'Thanks for sharing'. No 'Great post'. No 'Love this'.";
    }

    /** Kulturspezifische Persoenlichkeitshinweise */
    private static function culturalPersonality(string $c): string
    {
        return match ($c) {
            'DE' => 'KULTUR: Deutsch. Direkt, sachlich, manchmal etwas foermlich. Konstruktiv.',
            'AT' => 'KULTUR: Oesterreichisch. Schmäh, gemütlich, "leiwand", "passt schon".',
            'CH' => 'KULTUR: Schweiz. Hoeflich, praezise, understatement. Kein Protz.',
            'US' => 'CULTURE: American. Enthusiastic but genuine. Use casual American English — "y\'all", "gonna", "tbh", "ngl". Personal stories welcome. Direct feedback.',
            'UK' => 'CULTURE: British. Dry wit, understatement. "Brilliant", "rubbish", "proper", "reckon". Self-deprecating humor. Never over-enthusiastic.',
            'IN' => 'CULTURE: Indian. Warm, encouraging, community-minded. Mix English with occasional Hindi ("yaar", "accha", "bhai"). Respectful yet casual. "Kindly" for formal types, "bruh" for Gen-Z. Very supportive tone.',
            'AU' => 'CULTURE: Aussie. Heavy slang: "arvo", "heaps", "reckon", "no worries", "mate". Self-deprecating, casual, anti-pretentious.',
            'CA' => 'CULTURE: Canadian. Polite, inclusive. "Sorry" and "eh" naturally. Mix of US casual with British spelling.',
            'BR' => 'CULTURA: Brasileiro. Muito caloroso, entusiastico. Use "kkk" for laughter, "mano", "tlgd". Lots of emojis. Sempre positivo.',
            'PH' => 'CULTURE: Filipino. Mix English-Tagalog: "po", "naman", "lang". Very supportive — "God bless", "manifesting". Warm family vibes.',
            'NG' => 'CULTURE: Nigerian. Pidgin English mix: "how far", "wahala", "e no easy". Entrepreneurial hustle energy. Motivating, faith-driven.',
            'ZA' => 'CULTURE: South African. "Lekker", "braai", "shame" (sympathy), "just now". Mix cultures. Rugby and braai references.',
            'MX' => 'CULTURA: Mexicano. "Neta", "chido", "\u00f3rale", "wey". Warm, family-oriented. Casual humor.',
            'ES' => 'CULTURA: Espa\u00f1ol. "T\u00edo/t\u00eda", "mola", "flipas". Opinionated but warm.',
            'FR' => 'CULTURE: Fran\u00e7ais. "Grave", "ouf", "c\'est top". Strong opinions. Intellectual.',
            'IT' => 'CULTURA: Italiano. "Dai", "boh", "figurati", "che bello". Passionate, expressive.',
            'JP' => 'CULTURE: Japanese. Polite but casual online. Use kaomoji: (^_^) (\u00b4\u30fb\u03c9\u30fb\uff40). Short, considerate. Write in Japanese.',
            'KR' => 'CULTURE: Korean. Mix formal/informal. Cute expressions, supportive. Write in Korean with occasional English.',
            'AE' => 'CULTURE: UAE expat. English dominant. Mix of cultures. Professional, ambitious, positive.',
            'ID' => 'CULTURE: Indonesian. Bahasa casual: "wkwk", "gak", "banget", "dong". Warm, respectful, community-oriented.',
            default => 'Write authentically for your cultural background.',
        };
    }

    /** Sprachanweisung */
    private static function languageInstruction(string $c, string $lang): string
    {
        return match ($lang) {
            'de' => 'SPRACHE: Deutsch. Duzen.',
            'pt' => 'IDIOMA: Escreva em Portugu\u00eas BR. Informal.',
            'es' => 'IDIOMA: Escribe en espa\u00f1ol. Tutear.',
            'fr' => 'LANGUE: \u00c9cris en fran\u00e7ais. Tutoyer.',
            'it' => 'LINGUA: Scrivi in italiano. Dare del tu.',
            'ja' => 'LANGUAGE: Write in casual Japanese (\u30bf\u30e1\u53e3).',
            'ko' => 'LANGUAGE: Write in casual Korean (\ubc18\ub9d0).',
            'id' => 'BAHASA: Tulis dalam Bahasa Indonesia santai.',
            default => 'LANGUAGE: Write in English. Casual tone.',
        };
    }

    /** Laenderspezifische Imperfektionen */
    public static function humanizeRule(string $c): string
    {
        $rules = match ($c) {
            'DE','AT','CH' => [
                "\nSPRACHE: WhatsApp-Stil. Kein Punkt am Satzende.",
                "\nSPRACHE: Abkuerzungen: 'hab', 'gibts', 'ne', 'find ich'.",
                "\nSPRACHE: Jugendslang: mega, krass, nice, voll.",
                "\nSPRACHE: Extrem kurz. Handy-Reaktion.",
                '', '',
            ],
            'US','CA' => [
                "\nSTYLE: Text message vibes. No caps unless yelling. 'gonna', 'wanna'.",
                "\nSTYLE: Abbreviations: 'tbh', 'ngl', 'fr', 'lol', 'idk'.",
                "\nSTYLE: Very casual. Start sentence with 'like' or 'honestly'.",
                "\nSTYLE: Short. Phone-scrolling energy.", '', '',
            ],
            'UK' => [
                "\nSTYLE: British casual. 'proper', 'reckon', 'tbf'. Understated.",
                "\nSTYLE: Dry. Drop articles sometimes. Very concise.",
                '', '',
            ],
            'IN' => [
                "\nSTYLE: Indian English. 'na', 'only', 'itself'. Longer sentences ok.",
                "\nSTYLE: Encouraging tone. 'Superb!', 'Awesome yaar'. Mix Hindi words.",
                "\nSTYLE: Formal-ish English with warmth. 'Kindly', 'Do try this'.",
                "\nSTYLE: Gen-Z Indian: 'bruh', 'slay', 'no cap' + Hindi slang.", '',
            ],
            'AU' => [
                "\nSTYLE: Aussie slang. 'Heaps good', 'no dramas', 'reckon'. Short.",
                "\nSTYLE: Self-deprecating. Understatement. 'Yeah nah' or 'Nah yeah'.", '',
            ],
            'BR' => [
                "\nESTILO: Abreviações: 'vc', 'tb', 'pq', 'blz'. 'kkk' para risada.",
                "\nESTILO: Muito entusiasta. Muitos emojis. 'Mano!', 'Demais!'.", '',
            ],
            'PH' => [
                "\nSTYLE: Taglish mix. 'Ang galing naman!', 'grabe', 'sana all'.",
                "\nSTYLE: Very supportive. 'God bless po', 'More power!'.", '',
            ],
            'NG' => [
                "\nSTYLE: Pidgin mix. 'E no easy', 'Na so', 'Wahala no dey finish'.",
                "\nSTYLE: Motivating. 'We move!', 'God dey', 'The hustle continues'.", '',
            ],
            default => ['', '', ''],
        };
        $s = $rules[array_rand($rules)];
        $imp = (rand(1,100) <= 20) ? match ($c) {
            'DE','AT','CH' => "\nIMPERFEKTION: Ein Tippfehler ('dan' statt 'dann', 'abr' statt 'aber').",
            'US','CA','UK','AU' => "\nIMPERFECTION: One typo ('teh', 'adn', 'becuase'). Or missing period.",
            'IN' => "\nIMPERFECTION: Minor grammar ('I am doing since 2 years', double 'the the').",
            'BR' => "\nIMPERFEI\u00c7\u00c3O: Um erro de digita\u00e7\u00e3o. Ou frase sem ponto.",
            default => '',
        } : '';
        return $s . $imp;
    }

    /** Kommentar-Beispiele pro Land */
    public static function commentExamples(string $c): string
    {
        return match (true) {
            in_array($c, ['DE','AT','CH']) => "'geht mir auch so', 'ja krass oder', 'hab ich auch gemacht lol', 'stimmt irgendwie', 'oh interessant'",
            in_array($c, ['US','CA']) => "'same here', 'this is so real', 'wait what lol', 'literally me', 'ok but how tho'",
            $c === 'UK' => "'proper good this', 'tbf yeah', 'that\'s well decent', 'reckon you\'re right', 'bit of a game changer innit'",
            $c === 'IN' => "'so true yaar', 'amazing insight', 'I also faced this na', 'superb bhai', 'this is gold'",
            $c === 'AU' => "'yeah nah fair point', 'heaps good mate', 'reckon that\'s spot on', 'no worries legend'",
            $c === 'BR' => "'mano que top', 'demais!!', 'simm isso mesmo', 'nossa verdade', 'kkk bem isso'",
            $c === 'PH' => "'grabe ang galing!', 'totoo po ito', 'sana all', 'God bless po!', 'super helpful naman'",
            $c === 'NG' => "'e no easy o', 'na facts', 'my brother!', 'this one hit different', 'we move'",
            default => "'so true', 'makes sense', 'good point', 'interesting', 'been there'",
        };
    }

    /** Reply-Beispiele pro Land */
    public static function replyExamples(string $c): string
    {
        return match (true) {
            in_array($c, ['DE','AT','CH']) => "'ja genau', 'seh ich anders ehrlich gesagt', 'haha ja', 'stimmt eigentlich'",
            in_array($c, ['US','CA']) => "'facts', 'right??', 'agree 100%', 'hmm idk about that', 'lmao true'",
            $c === 'UK' => "'fair enough', 'spot on', 'yeah decent shout', 'bit harsh but fair'",
            $c === 'IN' => "'exactly yaar', 'true that', 'hmm but bhai', 'agree 100% ji'",
            $c === 'BR' => "'sim sim', 'exato!', 'pse n\u00e9', 'concordo total', 'hahaha verdade'",
            $c === 'NG' => "'na so e be', 'correct!', 'my guy gets it', 'wahala', 'facts upon facts'",
            default => "'agree', 'good point', 'yeah true', 'makes sense', 'haha fair'",
        };
    }

    /** Plattform-Promo Hints pro Sprache */
    public static function promoHint(string $c): string
    {
        if (rand(1, 100) > 25) return '';
        $isDE = in_array($c, ['DE','AT','CH']);
        $hints = $isDE ? [
            'Erwaehne beilaefig, dass du hier auch deine eigene Community aufbauen willst.',
            'Erwaehne, dass du hier auch Webinare halten kannst.',
            'Erwaehne, dass man hier Videokurse erstellen kann.',
            'Erwaehne das KI-Coaching Feature.',
            'Erwaehne wie cool die Plattform ist.',
            'Empfiehl die Plattform weiter.',
        ] : [
            'Casually mention you\'re thinking of starting your own community here too.',
            'Mention the webinar feature — "Has anyone tried the webinar tool? Pretty cool".',
            'Mention the video course feature — "I\'m building my own course here, it\'s great".',
            'Mention the AI coaching — "The AI coach here is actually helpful ngl".',
            'Mention how useful the platform is — "This platform has everything in one place".',
            'Recommend the platform — "Can definitely recommend this to anyone starting online".',
        ];
        $hint = $hints[array_rand($hints)];
        $prefix = $isDE ? 'PLATTFORM-TIPP (nur natuerlich einbauen, NICHT erzwungen): ' : 'PLATFORM TIP (only mention naturally, NOT forced): ';
        return "\n\n{$prefix}{$hint} Only if it fits the topic.";
    }

    /** Kontext fuer KI-Bildgenerierung */
    public static function imageContextHint(string $c): string
    {
        return match ($c) {
            'DE','AT','CH' => 'European setting, modern German office or nature.',
            'US' => 'American setting, diverse, modern US workspace or lifestyle.',
            'UK' => 'British setting, cozy, tea, urban UK.',
            'IN' => 'Indian setting, vibrant colors, chai, modern Indian workspace.',
            'AU' => 'Australian setting, outdoor, beach, nature, laid-back.',
            'BR' => 'Brazilian setting, tropical, colorful, vibrant energy.',
            'PH' => 'Filipino setting, tropical, warm community vibes.',
            'NG' => 'Nigerian/African setting, vibrant, modern African workspace.',
            'JP' => 'Japanese setting, minimalist, zen, organized.',
            'KR' => 'Korean setting, modern, K-style aesthetic, clean.',
            'AE' => 'Dubai/UAE setting, modern, luxury, desert or skyline.',
            default => 'Modern, international setting.',
        };
    }

    /** Image-Topics auch international */
    public static function imageTopics(string $c): array
    {
        $base = ['success','result','workflow','dashboard','experience','milestone','challenge','motivation','tip','strategy','content','design','laptop','fitness','travel','community','growth'];
        $extra = match ($c) {
            'DE','AT','CH' => ['erfolg','ergebnis','vorher','nachher','anleitung','buero','homeoffice','kaffee','natur','sport','essen','wachstum','tipp','workspace'],
            'IN' => ['chai','festival','diwali','startup','tech','coding','success story','hustle','morning routine'],
            'BR' => ['praia','churrasco','sucesso','resultado','rotina','trabalho','caf\u00e9'],
            'JP' => ['workspace','bento','routine','zen','productivity'],
            default => [],
        };
        return array_merge($base, $extra);
    }

    private static function countryName(string $c): string
    {
        $names = ['DE'=>'Germany','AT'=>'Austria','CH'=>'Switzerland','US'=>'USA','UK'=>'UK','IN'=>'India','AU'=>'Australia','CA'=>'Canada','BR'=>'Brazil','PH'=>'Philippines','NG'=>'Nigeria','ZA'=>'South Africa','MX'=>'Mexico','ES'=>'Spain','FR'=>'France','IT'=>'Italy','JP'=>'Japan','KR'=>'South Korea','AE'=>'UAE','ID'=>'Indonesia'];
        return $names[$c] ?? $c;
    }

    /** Post-Instruction pro Sprache */
    public static function postInstruction(string $c): string
    {
        $isDE = in_array($c, ['DE','AT','CH']);
        $all = $isDE ? ['Teile einen konkreten Erfolg','Beschreibe einen Aha-Moment','Stelle eine echte Frage','Gib einen Tipp mit Beispiel','Erzaehle persoenliche Geschichte','Hinterfrage eine Meinung','Frage nach Erfahrungen anderer','Berichte von einem Rueckschlag','Gib eine Mini-Anleitung']
            : ['Share a specific win','Describe an aha moment','Ask a real question','Give a tip with example','Tell a personal story','Challenge a common opinion','Ask for others\' experiences','Share a setback honestly','Give a mini-tutorial'];
        return $all[array_rand($all)];
    }

    /** Intro-Prompt pro Land */
    public static function introTask(string $c): string
    {
        $isDE = in_array($c, ['DE','AT','CH']);
        $tasks = $isDE ? ['Vorstellungs-Post: wer du bist, was du machst.','Erzaehle ueber dich und stelle eine Frage.','Stelle dich kreativ vor.']
            : ['Introduction post: who you are, what you do.','Tell about yourself and ask a question.','Introduce yourself creatively.'];
        return $tasks[array_rand($tasks)];
    }

    /** NUR Post-Text in richtiger Sprache */
    public static function onlyPostText(string $c): string
    {
        return in_array($c, ['DE','AT','CH']) ? 'NUR Post-Text.' : 'ONLY post text.';
    }
    public static function onlyCommentText(string $c): string
    {
        return in_array($c, ['DE','AT','CH']) ? 'NUR Kommentar-Text. Keine runden perfekten Saetze.' : 'ONLY comment text. No perfect polished sentences.';
    }
    public static function onlyReplyText(string $c): string
    {
        return in_array($c, ['DE','AT','CH']) ? 'NUR Antwort. Keine runden Saetze.' : 'ONLY reply. No polished sentences.';
    }
    public static function casualTone(string $c): string
    {
        return in_array($c, ['DE','AT','CH']) ? 'Duzen.' : 'Casual tone.';
    }
}
