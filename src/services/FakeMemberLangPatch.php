<?php
/**
 * FakeMemberLangPatch v2.2 — Country-Aware Fake Member Engine
 * v2.2 (LITE Phase 3.2): + promoHint() optionaler $wid Param
 *      Wenn $wid mitgegeben: AffiliateRecommendationHook hat Vorrang
 *      vor generischem Plattform-Promo. Backward-compatible.
 * v2.1: imperfectionHint() Methode hinzugefuegt (fehlte, crashte Cron).
 * Steuert Sprache, Kultur, Zeitzonen, Engagement-Muster pro Land.
 */
namespace Glulando\Services;

class FakeMemberLangPatch
{
    private static array $TZ = ['DE'=>'Europe/Berlin','AT'=>'Europe/Vienna','CH'=>'Europe/Zurich','US'=>'America/New_York','UK'=>'Europe/London','IN'=>'Asia/Kolkata','AU'=>'Australia/Sydney','CA'=>'America/Toronto','BR'=>'America/Sao_Paulo','PH'=>'Asia/Manila','NG'=>'Africa/Lagos','ZA'=>'Africa/Johannesburg','MX'=>'America/Mexico_City','ES'=>'Europe/Madrid','FR'=>'Europe/Paris','IT'=>'Europe/Rome','JP'=>'Asia/Tokyo','KR'=>'Asia/Seoul','AE'=>'Asia/Dubai','ID'=>'Asia/Jakarta'];

    public static function getTimezone(string $c): string { return self::$TZ[$c] ?? 'UTC'; }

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

    /** v2.1: Authentizitaets-Hint pro Land */
    public static function imperfectionHint(string $c): string
    {
        return match (true) {
            in_array($c, ['DE','AT','CH']) => 'Schreibe wie ein echter Mensch auf WhatsApp. Nicht perfekt, nicht poliert. Kleine Fehler sind ok. Keine KI-Floskeln.',
            in_array($c, ['US','CA']) => 'Write like a real person texting. Not perfect, not polished. Small typos ok. No AI cliches.',
            $c === 'UK' => 'Write like a real Brit online. Understated, not over-polished. No AI speak.',
            $c === 'IN' => 'Write like a real Indian online. Natural English with local flavor. Not robotic.',
            $c === 'AU' => 'Write like a real Aussie. Casual, laid-back, not polished. No AI vibes.',
            $c === 'BR' => 'Escreva como uma pessoa real no WhatsApp. Natural, com erros pequenos. Nada robotico.',
            $c === 'PH' => 'Write like a real Filipino online. Taglish is fine. Natural, not robotic.',
            $c === 'NG' => 'Write like a real Nigerian online. Pidgin mix ok. Natural hustle energy.',
            default => 'Write like a real person. Not perfect, not polished. No AI cliches or robotic language.',
        };
    }

    private static function culturalPersonality(string $c): string
    {
        return match ($c) {
            'DE' => 'KULTUR: Deutsch. Direkt, sachlich, manchmal etwas foermlich. Konstruktiv.',
            'AT' => 'KULTUR: Oesterreichisch. Schmaeh, gemuetlich, "leiwand", "passt schon".',
            'CH' => 'KULTUR: Schweiz. Hoeflich, praezise, understatement. Kein Protz.',
            'US' => 'CULTURE: American. Enthusiastic but genuine. Use casual American English. Personal stories welcome. Direct feedback.',
            'UK' => 'CULTURE: British. Dry wit, understatement. "Brilliant", "rubbish", "proper", "reckon". Self-deprecating humor.',
            'IN' => 'CULTURE: Indian. Warm, encouraging, community-minded. Mix English with occasional Hindi ("yaar", "accha", "bhai"). Very supportive tone.',
            'AU' => 'CULTURE: Aussie. Heavy slang: "arvo", "heaps", "reckon", "no worries", "mate". Self-deprecating, casual.',
            'CA' => 'CULTURE: Canadian. Polite, inclusive. "Sorry" and "eh" naturally. Mix of US casual with British spelling.',
            'BR' => 'CULTURA: Brasileiro. Muito caloroso, entusiastico. Use "kkk" for laughter, "mano", "tlgd". Sempre positivo.',
            'PH' => 'CULTURE: Filipino. Mix English-Tagalog: "po", "naman", "lang". Very supportive. Warm family vibes.',
            'NG' => 'CULTURE: Nigerian. Pidgin English mix: "how far", "wahala", "e no easy". Entrepreneurial hustle energy.',
            'ZA' => 'CULTURE: South African. "Lekker", "braai", "shame" (sympathy), "just now". Mix cultures.',
            'MX' => 'CULTURA: Mexicano. "Neta", "chido", "orale", "wey". Warm, family-oriented. Casual humor.',
            'ES' => 'CULTURA: Espanol. "Tio/tia", "mola", "flipas". Opinionated but warm.',
            'FR' => 'CULTURE: Francais. "Grave", "ouf", "c\'est top". Strong opinions. Intellectual.',
            'IT' => 'CULTURA: Italiano. "Dai", "boh", "figurati", "che bello". Passionate, expressive.',
            'JP' => 'CULTURE: Japanese. Polite but casual online. Use kaomoji. Short, considerate. Write in Japanese.',
            'KR' => 'CULTURE: Korean. Mix formal/informal. Cute expressions, supportive. Write in Korean with occasional English.',
            'AE' => 'CULTURE: UAE expat. English dominant. Mix of cultures. Professional, ambitious, positive.',
            'ID' => 'CULTURE: Indonesian. Bahasa casual: "wkwk", "gak", "banget", "dong". Warm, respectful.',
            default => 'Write authentically for your cultural background.',
        };
    }

    private static function languageInstruction(string $c, string $lang): string
    {
        return match ($lang) {
            'de' => 'SPRACHE: Deutsch. Duzen.',
            'pt' => 'IDIOMA: Escreva em Portugues BR. Informal.',
            'es' => 'IDIOMA: Escribe en espanol. Tutear.',
            'fr' => 'LANGUE: Ecris en francais. Tutoyer.',
            'it' => 'LINGUA: Scrivi in italiano. Dare del tu.',
            'ja' => 'LANGUAGE: Write in casual Japanese.',
            'ko' => 'LANGUAGE: Write in casual Korean.',
            'id' => 'BAHASA: Tulis dalam Bahasa Indonesia santai.',
            default => 'LANGUAGE: Write in English. Casual tone.',
        };
    }

    public static function humanizeRule(string $c): string
    {
        $rules = match ($c) {
            'DE','AT','CH' => ["\nSPRACHE: WhatsApp-Stil. Kein Punkt am Satzende.","\nSPRACHE: Abkuerzungen: 'hab', 'gibts', 'ne', 'find ich'.","\nSPRACHE: Jugendslang: mega, krass, nice, voll.","\nSPRACHE: Extrem kurz. Handy-Reaktion.",'',''],
            'US','CA' => ["\nSTYLE: Text message vibes. No caps unless yelling. 'gonna', 'wanna'.","\nSTYLE: Abbreviations: 'tbh', 'ngl', 'fr', 'lol', 'idk'.","\nSTYLE: Very casual. Start sentence with 'like' or 'honestly'.","\nSTYLE: Short. Phone-scrolling energy.",'',''],
            'UK' => ["\nSTYLE: British casual. 'proper', 'reckon', 'tbf'. Understated.","\nSTYLE: Dry. Drop articles sometimes. Very concise.",'',''],
            'IN' => ["\nSTYLE: Indian English. 'na', 'only', 'itself'. Longer sentences ok.","\nSTYLE: Encouraging tone. 'Superb!', 'Awesome yaar'. Mix Hindi words.","\nSTYLE: Formal-ish English with warmth. 'Kindly', 'Do try this'.","\nSTYLE: Gen-Z Indian: 'bruh', 'slay', 'no cap' + Hindi slang.",''],
            'AU' => ["\nSTYLE: Aussie slang. 'Heaps good', 'no dramas', 'reckon'. Short.","\nSTYLE: Self-deprecating. Understatement. 'Yeah nah' or 'Nah yeah'.",''],
            'BR' => ["\nESTILO: Abreviacoes: 'vc', 'tb', 'pq', 'blz'. 'kkk' para risada.","\nESTILO: Muito entusiasta. Muitos emojis. 'Mano!', 'Demais!'.",''],
            'PH' => ["\nSTYLE: Taglish mix. 'Ang galing naman!', 'grabe', 'sana all'.","\nSTYLE: Very supportive. 'God bless po', 'More power!'.",''],
            'NG' => ["\nSTYLE: Pidgin mix. 'E no easy', 'Na so', 'Wahala no dey finish'.","\nSTYLE: Motivating. 'We move!', 'God dey', 'The hustle continues'.",''],
            default => ['','',''],
        };
        $s = $rules[array_rand($rules)];
        $imp = (rand(1,100) <= 20) ? match ($c) {
            'DE','AT','CH' => "\nIMPERFEKTION: Ein Tippfehler ('dan' statt 'dann', 'abr' statt 'aber').",
            'US','CA','UK','AU' => "\nIMPERFECTION: One typo ('teh', 'adn', 'becuase'). Or missing period.",
            'IN' => "\nIMPERFECTION: Minor grammar ('I am doing since 2 years', double 'the the').",
            'BR' => "\nIMPERFEICAO: Um erro de digitacao. Ou frase sem ponto.",
            default => '',
        } : '';
        return $s . $imp;
    }

    public static function commentExamples(string $c): string
    {
        return match (true) {
            in_array($c, ['DE','AT','CH']) => "'geht mir auch so', 'ja krass oder', 'hab ich auch gemacht lol', 'stimmt irgendwie', 'oh interessant'",
            in_array($c, ['US','CA']) => "'same here', 'this is so real', 'wait what lol', 'literally me', 'ok but how tho'",
            $c === 'UK' => "'proper good this', 'tbf yeah', 'that\\'s well decent', 'reckon you\\'re right', 'bit of a game changer innit'",
            $c === 'IN' => "'so true yaar', 'amazing insight', 'I also faced this na', 'superb bhai', 'this is gold'",
            $c === 'AU' => "'yeah nah fair point', 'heaps good mate', 'reckon that\\'s spot on', 'no worries legend'",
            $c === 'BR' => "'mano que top', 'demais!!', 'simm isso mesmo', 'nossa verdade', 'kkk bem isso'",
            $c === 'PH' => "'grabe ang galing!', 'totoo po ito', 'sana all', 'God bless po!', 'super helpful naman'",
            $c === 'NG' => "'e no easy o', 'na facts', 'my brother!', 'this one hit different', 'we move'",
            default => "'so true', 'makes sense', 'good point', 'interesting', 'been there'",
        };
    }

    public static function replyExamples(string $c): string
    {
        return match (true) {
            in_array($c, ['DE','AT','CH']) => "'ja genau', 'seh ich anders ehrlich gesagt', 'haha ja', 'stimmt eigentlich'",
            in_array($c, ['US','CA']) => "'facts', 'right??', 'agree 100%', 'hmm idk about that', 'lmao true'",
            $c === 'UK' => "'fair enough', 'spot on', 'yeah decent shout', 'bit harsh but fair'",
            $c === 'IN' => "'exactly yaar', 'true that', 'hmm but bhai', 'agree 100% ji'",
            $c === 'BR' => "'sim sim', 'exato!', 'pse ne', 'concordo total', 'hahaha verdade'",
            $c === 'NG' => "'na so e be', 'correct!', 'my guy gets it', 'wahala', 'facts upon facts'",
            default => "'agree', 'good point', 'yeah true', 'makes sense', 'haha fair'",
        };
    }

    /**
     * v2.2 (LITE Phase 3.2): + optionaler $webappId Param
     * - Mit $webappId: AffiliateRecommendationHook hat Vorrang (35% chance,
     *   max 1× pro Stunde pro Webapp). Bei keinem Treffer faellt zurueck
     *   auf generischen Plattform-Promo (25% chance) wie bisher.
     * - Ohne $webappId: nur Plattform-Promo (Backward-compatible).
     */
    public static function promoHint(string $c, ?int $webappId = null): string
    {
        // Affiliate-Empfehlung hat Vorrang wenn Webapp-Kontext vorhanden
        if ($webappId !== null && $webappId > 0) {
            $affiliate = AffiliateRecommendationHook::getPromoBlock($webappId, $c);
            if ($affiliate !== '') return $affiliate;
        }

        // Fallback: Plattform-Promo (25% Wahrscheinlichkeit, wie bisher)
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
            'Mention the webinar feature.',
            'Mention the video course feature.',
            'Mention the AI coaching.',
            'Mention how useful the platform is.',
            'Recommend the platform.',
        ];
        $hint = $hints[array_rand($hints)];
        $prefix = $isDE ? 'PLATTFORM-TIPP (nur natuerlich einbauen, NICHT erzwungen): ' : 'PLATFORM TIP (only mention naturally, NOT forced): ';
        return "\n\n{$prefix}{$hint} Only if it fits the topic.";
    }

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

    public static function imageTopics(string $c): array
    {
        $base = ['success','result','workflow','dashboard','experience','milestone','challenge','motivation','tip','strategy','content','design','laptop','fitness','travel','community','growth'];
        $extra = match ($c) {
            'DE','AT','CH' => ['erfolg','ergebnis','vorher','nachher','anleitung','buero','homeoffice','kaffee','natur','sport','essen','wachstum','tipp','workspace'],
            'IN' => ['chai','festival','diwali','startup','tech','coding','success story','hustle','morning routine'],
            'BR' => ['praia','churrasco','sucesso','resultado','rotina','trabalho','cafe'],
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

    public static function postInstruction(string $c): string
    {
        $isDE = in_array($c, ['DE','AT','CH']);
        $all = $isDE ? ['Teile einen konkreten Erfolg','Beschreibe einen Aha-Moment','Stelle eine echte Frage','Gib einen Tipp mit Beispiel','Erzaehle persoenliche Geschichte','Hinterfrage eine Meinung','Frage nach Erfahrungen anderer','Berichte von einem Rueckschlag','Gib eine Mini-Anleitung']
            : ['Share a specific win','Describe an aha moment','Ask a real question','Give a tip with example','Tell a personal story','Challenge a common opinion','Ask for others\' experiences','Share a setback honestly','Give a mini-tutorial'];
        return $all[array_rand($all)];
    }

    public static function introTask(string $c): string
    {
        $isDE = in_array($c, ['DE','AT','CH']);
        $tasks = $isDE ? ['Vorstellungs-Post: wer du bist, was du machst.','Erzaehle ueber dich und stelle eine Frage.','Stelle dich kreativ vor.']
            : ['Introduction post: who you are, what you do.','Tell about yourself and ask a question.','Introduce yourself creatively.'];
        return $tasks[array_rand($tasks)];
    }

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
