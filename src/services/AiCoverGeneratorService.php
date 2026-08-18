<?php
/**
 * glulando.de — AI Cover Generator Service v5.7
 * v5.7: TEXT-RENDERING FIX — Erstwahl ist jetzt Nano Banana Pro
 *       (gemini-3-pro-image-preview): deutlich bessere, korrekte
 *       Schrift-Darstellung inkl. deutscher Umlaute. Fallback bleibt
 *       gemini-2.5-flash-image. Zusaetzlich harter Text-Block im Prompt
 *       mit Buchstaben-fuer-Buchstaben-Referenz (spellOut) gegen
 *       Vertipper wie "verdidien" statt "verdienen".
 *       GEMINI_MAX_TRIES 2 -> 1 (Modell-Kette ersetzt den Retry),
 *       Timeout 120 -> 150s (Pro denkt vor dem Rendern).
 * v5.6: DS24-Variante fuellt das Feld jetzt aus — squarePng() trimmt zuerst
 *       die transparenten Raender weg (Alpha-Bounding-Box) und skaliert die
 *       Box dann formatfuellend (nur ~5% Sicherheitsrand) ins Quadrat.
 * v5.5: + Box MITTIG (Prompt) + transparentizeUrl() (DS24, transparent, 500px).
 * v5.4: BREITES FORMAT — imageConfig.aspectRatio="16:9" (Querformat).
 * v5.3: ROBUSTHEIT — callGemini bis zu 2 Versuche pro Modell (Retry).
 * v5.2: Totes gemini-3.1-flash-image entfernt (120s Timeout pro Cover).
 * v5.1: Header-Auth statt ?key= Query. Besseres Error-Logging.
 * v5.0: ABWECHSLUNGSREICHE COVERS (5 Motiv-Pools x 8 Layouts pro Thema).
 * v4.1: Hell/Dunkel-Balance
 */

namespace Glulando\Services;

class AiCoverGeneratorService
{
    private const OUT_DIR    = '/home/glulando/htdocs/glulando.de/public/uploads/covers';
    private const FLUX_MODEL = 'fal-ai/flux/dev';
    private const REMBG      = 'fal-ai/birefnet';
    private const SMALL_SIZE = 400;
    private const DS24_SIZE  = 500;   // v5.5: DS24-Produktbild max. 500px Breite

    // Gemini Bild-Modelle — in Reihenfolge probieren (erstes verfuegbares gewinnt)
    // v5.7: Nano Banana Pro zuerst (bestes Text-Rendering), Flash als Fallback.
    private const GEMINI_IMAGE_MODELS = ['gemini-3-pro-image-preview', 'gemini-2.5-flash-image'];

    // v5.7: 1 Versuch pro Modell — die Modell-Kette uebernimmt den Retry.
    private const GEMINI_MAX_TRIES = 1;
    private const GEMINI_TIMEOUT   = 150;

    private static array $styles = [
        'minimal' => ['label'=>'Minimal Clean', 'tone'=>'light',
            'colors'=>'pure crisp white box with a single bold accent color (electric blue, coral, or mint)',
            'lighting'=>'bright even soft studio lighting, no harsh shadows',
            'background'=>'pure bright white seamless studio backdrop'],
        'editorial' => ['label'=>'Editorial Magazine', 'tone'=>'light',
            'colors'=>'sophisticated cream and off-white box with one bold accent color, premium paper texture',
            'lighting'=>'bright natural magazine photography lighting, soft diffused',
            'background'=>'clean bright neutral backdrop, fashion editorial studio'],
        'natural' => ['label'=>'Natur & Organisch', 'tone'=>'light',
            'colors'=>'warm beige, sage green, and terracotta box with natural organic textures',
            'lighting'=>'bright warm golden-hour natural daylight, soft shadows',
            'background'=>'light airy outdoor scene with softly blurred greenery and natural wooden surface'],
        'pastel' => ['label'=>'Pastel & Soft', 'tone'=>'light',
            'colors'=>'soft pastel palette: powder pink, baby blue, mint green, lavender, peach',
            'lighting'=>'bright soft diffused dreamy lighting, airy atmosphere',
            'background'=>'bright pastel gradient backdrop with floating soft shapes'],
        'warm' => ['label'=>'Warm Sunset', 'tone'=>'light',
            'colors'=>'warm gradient of terracotta, coral, amber gold, and cream',
            'lighting'=>'warm golden-hour glow, soft directional sunlight',
            'background'=>'bright warm gradient sunset atmosphere with subtle lens flare'],
        'vibrant' => ['label'=>'Vibrant & Bold', 'tone'=>'light',
            'colors'=>'vibrant high-saturation colors: electric magenta, cyan, yellow, bold gradients',
            'lighting'=>'bright pop-art lighting, energetic and crisp',
            'background'=>'bright clean white or bold gradient backdrop, high energy'],
        'modern_tech' => ['label'=>'Modern Tech', 'tone'=>'dark',
            'colors'=>'dark navy blue box with glowing cyan and electric-blue accents, metallic silver details',
            'lighting'=>'cinematic cyan rim light, glowing tech ambient',
            'background'=>'futuristic tech office with softly glowing network nodes, blurred depth'],
        'elegant' => ['label'=>'Elegant & Luxus', 'tone'=>'dark',
            'colors'=>'deep matte black box with rich gold foil, champagne highlights, embossed details',
            'lighting'=>'warm directional spotlight from upper left, dramatic',
            'background'=>'minimalistic luxury dark studio with subtle gold particles floating'],
        'dark_premium' => ['label'=>'Dark Premium', 'tone'=>'dark',
            'colors'=>'matte black box with glowing neon purple and electric pink accents',
            'lighting'=>'dramatic neon rim lighting, moody atmospheric',
            'background'=>'dark moody backdrop with subtle atmospheric smoke, cyberpunk aesthetic'],
        'cinematic' => ['label'=>'Cinematic', 'tone'=>'dark',
            'colors'=>'rich teal and warm orange box with deep cinematic contrast',
            'lighting'=>'dramatic film-like volumetric light rays, moody yet warm',
            'background'=>'cinematic dark scene with soft volumetric light beams and bokeh'],
    ];

    /** Pro Thema: 5 Motiv-Pools → pro Generierung wird random gewaehlt */
    private static array $topics = [
        'auto' => ['label'=>'Automatisch', 'pools'=>[
            'relevant minimalist icons matching the course topic',
        ]],
        'marketing' => ['label'=>'Online Marketing', 'pools'=>[
            'Growth focus: upward growth arrows, trending line charts rising diagonally, conversion funnel visualization, ascending bar graphs',
            'Social media focus: Instagram/TikTok/YouTube app icons, heart and like buttons, comment speech bubbles, hashtag symbols, notification badges',
            'Email marketing focus: envelope with flying letters, inbox mockup, newsletter template, sending arrows, open-rate percentages',
            'Audience focus: stylized people silhouettes networked together, megaphone with sound waves, globe with connected dots, magnet attracting people icons',
            'Analytics focus: dashboard mockup with KPI cards, pie chart segments, A/B test split screen, heatmap visualization, metrics cards',
        ]],
        'business' => ['label'=>'Business', 'pools'=>[
            'Corporate focus: briefcase, handshake, city skyline silhouette, architectural geometry',
            'Strategy focus: chess pieces, interlocking gears, roadmap path, target with arrow hitting bullseye',
            'Leadership focus: mountain peak with flag, podium, crown icon, compass pointing direction',
            'Team focus: multiple abstract business silhouettes, organizational chart tree, collaborative puzzle pieces',
            'Growth focus: ascending staircase, rocket launching, upward-trending graph with trajectory',
        ]],
        'finance' => ['label'=>'Finanzen', 'pools'=>[
            'Trading focus: candlestick chart patterns, trading dashboard mockup, percentage gains, bull market silhouette',
            'Coins focus: stacked gold coins, euro and dollar symbols, piggy bank illustration, treasure chest',
            'Crypto focus: bitcoin and ethereum symbols, blockchain chain visualization, digital wallet, node network',
            'Wealth focus: ascending stock chart with upward arrow, luxury watch silhouette, gold bars, safe vault door',
            'Planning focus: financial calculator, balance scale, pie chart portfolio, savings goal visualization',
        ]],
        'fitness' => ['label'=>'Fitness', 'pools'=>[
            'Action focus: dynamic athlete silhouette mid-motion, running figure with speed lines, jumping pose',
            'Equipment focus: dumbbells, kettlebells, barbell, resistance band, gym apparatus illustrations',
            'Body transformation focus: anatomy line-art, body silhouette evolution, muscle group diagram',
            'Tracking focus: stopwatch, heart-rate monitor display, fitness tracker mockup, step counter',
            'Training focus: stretching figure, plank pose silhouette, jump rope, training timer',
        ]],
        'esoteric' => ['label'=>'Esoterik', 'pools'=>[
            'Sacred geometry focus: mandala pattern, flower-of-life, metatrons cube, merkaba symbol',
            'Celestial focus: moon phases arrangement, zodiac wheel, constellation lines, starry cosmos',
            'Crystals focus: amethyst cluster, rose quartz, crystal geode, chakra stones arrangement',
            'Energy focus: aura circles radiating, chakra alignment diagram, energy waves, third-eye symbol',
            'Mystical focus: meditation silhouette with light rays, tarot card outlines, mystical sigils',
        ]],
        'health' => ['label'=>'Gesundheit', 'pools'=>[
            'Botanical focus: leaf motifs, herbs illustration, medicinal plants, floral wellness elements',
            'Anatomy focus: heart with pulse line, lung silhouette, brain outline, body in balance',
            'Mindful focus: meditation figure in lotus, sunrise over horizon, calm water ripples, yoga pose',
            'Nutrition focus: fresh vegetables illustrated, water droplets, smoothie glass, fruits arrangement',
            'Wellness focus: hand holding heart, healing light rays, spa elements, aromatherapy bottle',
        ]],
        'beauty' => ['label'=>'Beauty', 'pools'=>[
            'Floral focus: elegant rose outline, peony bloom, botanical garden elements, silk ribbons',
            'Products focus: perfume bottle, lipstick tube, cosmetic mirror, makeup brush set',
            'Abstract feminine focus: organic curves, flowing silk, gradient bubbles, feminine line-art',
            'Skincare focus: dewdrops on leaf, cream jar silhouette, serum bottle with dropper, facial diagram',
            'Luxury focus: gold compact mirror, jewelry chain, crystal bottle, rose petals',
        ]],
        'tech' => ['label'=>'Tech & KI', 'pools'=>[
            'Code focus: code brackets, binary stream, terminal window with cursor, syntax highlighting',
            'AI focus: neural network nodes connected, brain-circuit fusion, AI chip, robot silhouette',
            'Hardware focus: server rack silhouette, CPU chip, circuit board patterns, connected wires',
            'UI focus: futuristic holographic dashboard, data visualization, app interface mockup',
            'Innovation focus: lightbulb with circuit, connected dots forming innovation, futuristic geometry',
        ]],
        'realestate' => ['label'=>'Immobilien', 'pools'=>[
            'Building focus: modern house silhouette, city skyline, apartment block illustration',
            'Blueprint focus: architectural line drawing, floor plan sketch, measuring tools',
            'Keys focus: house keys bunch, front door with keyhole, welcome mat, sold sign',
            'Interior focus: furniture outlines, window with curtains, lamp silhouette, cozy fireplace',
            'Investment focus: house with upward arrow, property portfolio, location pin on map',
        ]],
        'mindset' => ['label'=>'Mindset', 'pools'=>[
            'Mountain focus: mountain peak at sunrise, climber reaching summit, flag at top',
            'Path focus: winding path forward, ascending staircase, open door revealing light',
            'Brain focus: lightbulb brain fusion, neuron constellation, idea spark, thought bubble',
            'Transformation focus: butterfly emerging from cocoon, seed growing into tree, phoenix rising',
            'Inspiration focus: rising sun, soaring bird, compass pointing north, unfolding map',
        ]],
        'relationship' => ['label'=>'Liebe & Dating', 'pools'=>[
            'Hearts focus: interlocking hearts, two silhouettes touching, delicate heart outlines floating',
            'Rings focus: crossed wedding rings, gold bands intertwined, eternal loop ribbons',
            'Nature focus: flower petals floating, butterflies in pair, candlelight, rose bouquet',
            'Connection focus: two intertwined curves, holding hands silhouette, connected puzzle pieces',
            'Romance focus: moonlight balcony scene, paper-cut couple, love letter, cupids arrow',
        ]],
        'food' => ['label'=>'Ernaehrung', 'pools'=>[
            'Ingredients focus: fresh vegetables illustrated, herbs bouquet, spice bowls arranged',
            'Kitchen focus: chef knife, wooden cutting board, whisk, cooking pot with steam',
            'Plating focus: artistic plated dish, top-view composition, garnished gourmet meal',
            'Baking focus: rolling pin, flour dusting, fresh bread loaf, pastry spiral',
            'Healthy focus: smoothie bowl, avocado half, salad composition, meal-prep containers',
        ]],
        'music' => ['label'=>'Musik & Kunst', 'pools'=>[
            'Notation focus: music notes flying, staff lines with clef, rhythm patterns',
            'Instruments focus: guitar silhouette, piano keys, drum kit, microphone on stand',
            'Sound focus: sound waves radiating, vinyl record spinning, audio spectrum bars',
            'Creative focus: paint strokes, creative splash, artistic brushes, color palette',
            'Stage focus: spotlight beams, concert silhouette, audio equipment rack',
        ]],
        'pet' => ['label'=>'Haustier', 'pools'=>[
            'Dog focus: dog silhouette, playful puppy, paw prints trail, wagging tail',
            'Cat focus: cat profile outline, curious kitten, cat paw, whiskers and ears',
            'Training focus: leash, clicker, treat bowl, training collar, command gestures',
            'Playful focus: ball, bone, fish toy, feather on string, bouncing movement',
            'Care focus: heart with paw, food bowl, brush, cozy pet bed',
        ]],
        'kids_edu' => ['label'=>'Kinder & Bildung', 'pools'=>[
            'Learning focus: open book, graduation cap, pencil, apple on stack of books',
            'Playful focus: colorful geometric shapes, building blocks, puzzle pieces, rainbow',
            'Alphabet focus: ABC letters floating, numbers, reading glasses, word-bubbles',
            'Creativity focus: crayons in jar, art supplies, paint splashes, star stickers',
            'Growth focus: growing plant from book, child silhouette reaching up, sunny classroom',
        ]],
    ];

    /** 8 Layout-Varianten → pro Generierung wird random gewaehlt */
    private static array $layouts = [
        'bold typography centered with hero illustration below — title dominates top two-thirds, graphics grouped at bottom',
        'large hero visual on the right side with vertical text block on the left — asymmetric two-column split',
        'typography stacked at the top with graphic elements arranged in a collage layout at the bottom',
        'oversized single hero graphic motif dominating the cover with title overlayed in corner',
        'asymmetric diagonal composition — title in upper-left quadrant, graphics clustered in lower-right',
        'minimalist with dominant bold typography and a single small thematic graphic in bottom corner',
        'magazine-style split layout with a bold vertical divider line separating title and visuals',
        'circular graphic motif centered with typography wrapping elegantly above and below',
    ];

    public static function styles(): array
    {
        $out = [];
        foreach (self::$styles as $id => $s) $out[] = ['id'=>$id, 'label'=>$s['label'], 'tone'=>$s['tone']];
        return $out;
    }

    public static function topics(): array
    {
        $out = [];
        foreach (self::$topics as $id => $t) $out[] = ['id'=>$id, 'label'=>$t['label']];
        return $out;
    }

    public static function generate(int $webappId, string $title, string $description = '',
                                    string $style = 'minimal', string $extraPrompt = '',
                                    bool $transparent = false, string $topic = 'auto'): array
    {
        if (!is_dir(self::OUT_DIR)) {
            if (!@mkdir(self::OUT_DIR, 0755, true) && !is_dir(self::OUT_DIR)) {
                return ['success'=>false, 'error'=>'Cover-Verzeichnis konnte nicht erstellt werden.'];
            }
        }

        $title = self::cleanTitle($title);
        $description = self::cleanTitle($description);

        $keys   = AiKeyResolver::resolve($webappId);
        $prompt = self::buildPrompt($title, $description, $style, $topic, $extraPrompt, $transparent);

        $imageData = null; $ext = 'png';

        if (!empty($keys->gemini_api_key)) {
            $imageData = self::callGemini($keys->gemini_api_key, $prompt);
            if ($imageData) error_log('[AiCoverGen] Gemini OK');
        }
        if (!$imageData && !empty($keys->openai_api_key)) {
            error_log('[AiCoverGen] Gemini failed, trying gpt-image-1');
            $imageData = self::callGptImage($keys->openai_api_key, $prompt);
        }
        if (!$imageData && !empty($keys->fal_api_key)) {
            error_log('[AiCoverGen] gpt-image-1 failed, trying Flux Dev');
            $fluxUrl = self::callFlux($keys->fal_api_key, $prompt);
            if ($fluxUrl) $imageData = self::downloadBinary($fluxUrl);
        }

        if (!$imageData) {
            return ['success'=>false, 'error'=>'Keine KI-Bild-API verfuegbar.'];
        }

        if ($transparent && !empty($keys->fal_api_key)) {
            $tmpName = 'tmp_' . uniqid() . '.png';
            $tmpPath = self::OUT_DIR . '/' . $tmpName;
            @file_put_contents($tmpPath, $imageData);
            $tmpUrl  = 'https://' . ($_SERVER['HTTP_HOST'] ?? 'glulando.de') . '/uploads/covers/' . $tmpName;
            $bgRemoved = self::callRemBg($keys->fal_api_key, $tmpUrl);
            @unlink($tmpPath);
            if ($bgRemoved) {
                $transparentData = self::downloadBinary($bgRemoved);
                if ($transparentData) { $imageData = $transparentData; $ext = 'png'; }
            }
        }

        $paths = self::storeBinary($imageData, $title, $transparent, $ext);
        if (!$paths) return ['success'=>false, 'error'=>'Speichern fehlgeschlagen.'];

        return ['success'=>true, 'url'=>$paths['url'], 'url_small'=>$paths['url_small'], 'transparent'=>$transparent];
    }

    /**
     * v5.5: DS24-Variante aus einem BEREITS generierten Cover.
     * Nimmt eine relative Cover-URL (/uploads/covers/xxx.png), entfernt den
     * Hintergrund via fal.ai birefnet und speichert ein quadratisches,
     * transparentes PNG (DS24-Limit: max 500px). Kein neuer Bild-Gen-Call.
     *
     * @return array{success:bool, url?:string, error?:string}
     */
    public static function transparentizeUrl(int $webappId, string $coverUrl): array
    {
        // Nur eigene Cover-URLs zulassen (Pfad-Sicherheit)
        $path = parse_url($coverUrl, PHP_URL_PATH) ?: $coverUrl;
        if (strpos($path, '/uploads/covers/') !== 0) {
            return ['success'=>false, 'error'=>'Ungueltige Cover-URL.'];
        }
        $filename = basename($path);
        if (!preg_match('/^[A-Za-z0-9_.-]+\.(png|jpg|jpeg|webp)$/i', $filename)) {
            return ['success'=>false, 'error'=>'Ungueltiger Dateiname.'];
        }
        $srcPath = self::OUT_DIR . '/' . $filename;
        if (!is_file($srcPath)) {
            return ['success'=>false, 'error'=>'Quell-Cover nicht gefunden.'];
        }

        $keys = AiKeyResolver::resolve($webappId);
        if (empty($keys->fal_api_key)) {
            return ['success'=>false, 'error'=>'Fuer transparente DS24-Variante wird ein fal.ai-Key benoetigt (in Integrations hinterlegen).'];
        }

        // Oeffentliche URL des Quell-Covers an fal.ai uebergeben
        $host   = $_SERVER['HTTP_HOST'] ?? 'glulando.de';
        $srcUrl = 'https://' . $host . '/uploads/covers/' . $filename;

        $bgRemoved = self::callRemBg($keys->fal_api_key, $srcUrl);
        if (!$bgRemoved) {
            return ['success'=>false, 'error'=>'Hintergrund-Entfernung fehlgeschlagen.'];
        }
        $binary = self::downloadBinary($bgRemoved);
        if (!$binary) {
            return ['success'=>false, 'error'=>'Transparentes Bild konnte nicht geladen werden.'];
        }

        // Quadratisch auf DS24-Groesse bringen, transparent, formatfuellend
        $square = self::squarePng($binary, self::DS24_SIZE);
        if (!$square) {
            return ['success'=>false, 'error'=>'Quadratische Skalierung fehlgeschlagen.'];
        }

        $base     = 'ds24_' . substr(md5($filename . microtime(true)), 0, 16);
        $outName  = $base . '.png';
        $outPath  = self::OUT_DIR . '/' . $outName;
        if (file_put_contents($outPath, $square) === false) {
            return ['success'=>false, 'error'=>'Speichern fehlgeschlagen.'];
        }

        return ['success'=>true, 'url'=>'/uploads/covers/' . $outName];
    }

    /**
     * v5.6: Trimmt transparente Raender (Alpha-Bounding-Box) und skaliert die
     * sichtbare Box FORMATFUELLEND in ein quadratisches transparentes Canvas
     * (nur ~5% Sicherheitsrand). So fuellt die Box das DS24-Feld aus.
     */
    private static function squarePng(string $binary, int $size): ?string
    {
        if (!function_exists('imagecreatefromstring')) return null;
        try {
            $src = @imagecreatefromstring($binary);
            if (!$src) return null;
            $sw = imagesx($src); $sh = imagesy($src);
            if ($sw < 1 || $sh < 1) { imagedestroy($src); return null; }

            // 1) Alpha-Bounding-Box ermitteln (sichtbare Pixel, alpha < 100)
            //    Schrittweite 2px fuer Performance bei grossen Bildern.
            $minX = $sw; $minY = $sh; $maxX = -1; $maxY = -1;
            $step = ($sw > 1200 || $sh > 1200) ? 3 : 2;
            for ($y = 0; $y < $sh; $y += $step) {
                for ($x = 0; $x < $sw; $x += $step) {
                    $rgba = imagecolorat($src, $x, $y);
                    $alpha = ($rgba >> 24) & 0x7F; // 0 = deckend, 127 = transparent
                    if ($alpha < 100) {
                        if ($x < $minX) $minX = $x;
                        if ($x > $maxX) $maxX = $x;
                        if ($y < $minY) $minY = $y;
                        if ($y > $maxY) $maxY = $y;
                    }
                }
            }
            // Fallback: nichts gefunden → ganzes Bild nutzen
            if ($maxX < 0 || $maxY < 0) {
                $minX = 0; $minY = 0; $maxX = $sw - 1; $maxY = $sh - 1;
            }
            // Rand etwas grosszuegiger fassen (Step-Ungenauigkeit ausgleichen)
            $minX = max(0, $minX - $step);
            $minY = max(0, $minY - $step);
            $maxX = min($sw - 1, $maxX + $step);
            $maxY = min($sh - 1, $maxY + $step);

            $cropW = max(1, $maxX - $minX + 1);
            $cropH = max(1, $maxY - $minY + 1);

            // 2) Formatfuellend ins Quadrat mit ~5% Sicherheitsrand
            $pad   = (int)round($size * 0.05);
            $avail = $size - 2 * $pad;
            $scale = min($avail / $cropW, $avail / $cropH);
            $nw = max(1, (int)round($cropW * $scale));
            $nh = max(1, (int)round($cropH * $scale));
            $dx = (int)(($size - $nw) / 2);
            $dy = (int)(($size - $nh) / 2);

            $dst = imagecreatetruecolor($size, $size);
            imagealphablending($dst, false);
            imagesavealpha($dst, true);
            imagefilledrectangle($dst, 0, 0, $size, $size, imagecolorallocatealpha($dst, 0, 0, 0, 127));
            imagealphablending($dst, true);
            imagecopyresampled($dst, $src, $dx, $dy, $minX, $minY, $nw, $nh, $cropW, $cropH);
            imagesavealpha($dst, true);

            ob_start();
            $ok = imagepng($dst, null, 6);
            $out = ob_get_clean();
            imagedestroy($src); imagedestroy($dst);
            return ($ok && $out) ? $out : null;
        } catch (\Throwable $e) {
            error_log('[AiCoverGen] squarePng: ' . $e->getMessage());
            return null;
        }
    }

    private static function cleanTitle(string $s): string
    {
        $s = preg_replace('/[-_]+/', ' ', $s);
        $s = preg_replace('/\s+/', ' ', $s);
        return trim($s);
    }

    /**
     * v5.7: Buchstaben-fuer-Buchstaben-Referenz, z.B.
     * "Geld verdienen" → "G-e-l-d  /  v-e-r-d-i-e-n-e-n".
     * Zwingt das Bildmodell zur korrekten Schreibweise.
     */
    private static function spellOut(string $s): string
    {
        $words = preg_split('/\s+/u', trim($s)) ?: [];
        $out = [];
        foreach ($words as $w) {
            if ($w === '') continue;
            $chars = preg_split('//u', $w, -1, PREG_SPLIT_NO_EMPTY) ?: [];
            if ($chars) $out[] = implode('-', $chars);
        }
        return implode('  /  ', $out);
    }

    /** Prompt mit zufaelliger Motiv-Pool + Layout-Kombination */
    private static function buildPrompt(string $title, string $desc, string $style, string $topic, string $extra, bool $transparent): string
    {
        $s   = self::$styles[$style] ?? self::$styles['minimal'];
        $top = self::$topics[$topic] ?? self::$topics['auto'];
        $t = self::escapeForPrompt(mb_substr($title, 0, 80));
        $d = self::escapeForPrompt(mb_substr($desc, 0, 120));
        $isLight = ($s['tone'] ?? 'light') === 'light';

        // Random pick: 1 Motiv-Pool + 1 Layout
        $pools = $top['pools'];
        $chosenPool = $pools[array_rand($pools)];
        $layout = self::$layouts[array_rand(self::$layouts)];

        if ($transparent) {
            $p = "A premium 3D software product box mockup, isolated on pure solid plain white background (no environment, no floor, no shadow spill). ";
        } else {
            // v5.5: Box exakt mittig im Bild platzieren
            $p = "A premium 3D software product box mockup, professional commercial product photography, wide landscape composition with the box CENTERED in the frame (horizontally centered), surrounded by a balanced scene on both sides. "
               . "The box stands upright on a " . ($isLight ? "clean bright" : "glossy reflective") . " surface. "
               . "Background: {$s['background']}, soft blurred depth of field filling the wide frame. "
               . "Lighting: {$s['lighting']}. ";
        }

        // Layout-Variante (zufaellig gewaehlt pro Generierung)
        $p .= "Cover LAYOUT for this specific design: {$layout}. ";

        // v5.7: Harte Text-Vorgabe — wichtigster Teil des Prompts
        $p .= "TEXT ON THE BOX COVER — this is the most important requirement of the whole image. ";
        $p .= "Main title, render it exactly character for character: \"{$t}\". ";
        $p .= "Letter-by-letter reference for the title (each word separated by a slash): " . self::spellOut($t) . ". ";
        if ($d) {
            $p .= "Subtitle line, render it exactly: \"{$d}\". ";
        }
        $p .= "Text rules: the language is German. Copy the wording verbatim, do not translate it, do not shorten it, do not rephrase it, do not correct it, and do not invent any additional words, letters, numbers, taglines, brand names or logos anywhere in the image. "
            . "Keep German umlauts and the sharp s exactly as given. Set the title in large bold modern sans-serif type: tack sharp, high contrast against its background, fully legible, correct letter spacing, no duplicated letters, no missing letters, no garbled or misspelled characters. ";

        $p .= "Design quality: designed by an award-winning graphic designer, premium editorial layout, magazine-cover quality with clear visual hierarchy and generous whitespace. ";
        $p .= "Box design colors: {$s['colors']}. ";

        // Zufaellig gewaehlter Motiv-Pool
        $p .= "Thematic graphic elements on the box cover ({$chosenPool}). ";
        $p .= "Integrate these graphics as a thoughtful composition — hero illustration or visual motif combined with supporting decorative elements and fine details. ";
        $p .= "Premium material finishes: subtle embossed textures, spot UV highlights, refined metallic or foil accents. ";
        $p .= "Inspired by top-tier design studios (Pentagram, Apple packaging, Aesop, premium book covers). ";

        if ($isLight) {
            $p .= "IMPORTANT TONE: The overall composition must be BRIGHT AND LIGHT, luminous airy atmosphere. Avoid dark moody tones, avoid heavy shadows, avoid black backgrounds. ";
        } else {
            $p .= "TONE: Refined dark moody atmosphere with dramatic contrast and cinematic lighting. ";
        }

        $p .= "Photorealistic rendering, ultra-sharp focus on readable typography and graphic details, commercial studio photography, 8K. ";
        if ($extra) $p .= "Additional user directions: " . self::escapeForPrompt(mb_substr($extra, 0, 300)) . ". ";
        $p .= "CRITICAL: (1) Before rendering, check the spelling of every word on the cover against the exact title and subtitle given above — they must match letter for letter. "
            . "(2) No other text anywhere in the image. "
            . "(3) Cover must look professionally designed by a human graphic designer. "
            . "(4) No watermarks, no fictional brand logos, no distorted elements.";
        return $p;
    }

    private static function escapeForPrompt(string $s): string
    {
        return trim(str_replace(['"', "\n", "\r"], [' ', ' ', ' '], $s));
    }

    /**
     * Gemini Bild-Generierung. Probiert die Modelle aus GEMINI_IMAGE_MODELS
     * der Reihe nach durch. Header-Auth statt ?key=.
     * v5.7: Nano Banana Pro zuerst (bestes Text-Rendering).
     * v5.4: imageConfig.aspectRatio="16:9" → breites Querformat.
     */
    private static function callGemini(string $key, string $prompt): ?string
    {
        foreach (self::GEMINI_IMAGE_MODELS as $model) {
            $url = 'https://generativelanguage.googleapis.com/v1beta/models/' . $model . ':generateContent';

            for ($try = 1; $try <= self::GEMINI_MAX_TRIES; $try++) {
                $resp = self::curlPostWithCode($url, [
                    'contents' => [['parts' => [['text' => $prompt]]]],
                    'generationConfig' => [
                        'imageConfig' => ['aspectRatio' => '16:9'],
                    ],
                ], ['Content-Type: application/json', 'x-goog-api-key: ' . $key], self::GEMINI_TIMEOUT);

                $body = $resp['body'];
                $code = $resp['code'];

                // cURL-Fehler (z.B. Timeout) → Retry, falls noch Versuche uebrig
                if ($body === null) {
                    error_log("[AiCoverGen] Gemini cURL-Fehler bei {$model} (Versuch {$try}/" . self::GEMINI_MAX_TRIES . ")");
                    if ($try < self::GEMINI_MAX_TRIES) { usleep(1500000); continue; }
                    break;
                }
                // Modell existiert nicht / kein Zugriff → naechstes Modell
                if ($code === 404 || $code === 403) {
                    error_log("[AiCoverGen] Gemini Modell {$model} nicht verfuegbar (HTTP {$code})");
                    break;
                }

                $data  = json_decode($body, true);
                $parts = $data['candidates'][0]['content']['parts'] ?? [];
                foreach ($parts as $part) {
                    $b64 = $part['inline_data']['data'] ?? $part['inlineData']['data'] ?? null;
                    if ($b64) {
                        error_log("[AiCoverGen] Gemini Bild via {$model} (Versuch {$try})");
                        return base64_decode($b64);
                    }
                }

                // HTTP-Antwort ohne Bild — bei 429/5xx Retry, sonst naechstes Modell
                error_log("[AiCoverGen] Gemini {$model} HTTP {$code}, kein Bild (Versuch {$try}): " . substr($body, 0, 200));
                if (($code === 429 || $code >= 500) && $try < self::GEMINI_MAX_TRIES) { usleep(1500000); continue; }
                break;
            }
        }
        return null;
    }

    private static function callGptImage(string $key, string $prompt): ?string
    {
        $body = self::curlPost('https://api.openai.com/v1/images/generations', [
            'model' => 'gpt-image-1', 'prompt' => $prompt,
            'size' => '1536x1024', 'quality' => 'high', 'n' => 1,
        ], ['Authorization: Bearer ' . $key, 'Content-Type: application/json'], 180);

        if ($body === null) return null;
        $data = json_decode($body, true);
        $b64 = $data['data'][0]['b64_json'] ?? null;
        if ($b64) return base64_decode($b64);
        if (!empty($data['data'][0]['url'])) return self::downloadBinary($data['data'][0]['url']);
        error_log('[AiCoverGen] gpt-image-1 Fehler: ' . substr($body, 0, 400));
        return null;
    }

    private static function callFlux(string $key, string $prompt): ?string
    {
        $body = self::curlPost('https://fal.run/' . self::FLUX_MODEL, [
            'prompt' => $prompt, 'image_size' => 'landscape_16_9', 'num_images' => 1,
            'num_inference_steps' => 40, 'guidance_scale' => 5.5, 'enable_safety_checker' => true,
        ], ['Authorization: Key ' . $key, 'Content-Type: application/json'], 120);
        if ($body === null) return null;
        $data = json_decode($body, true);
        return $data['images'][0]['url'] ?? null;
    }

    private static function callRemBg(string $key, string $imageUrl): ?string
    {
        $body = self::curlPost('https://fal.run/' . self::REMBG, ['image_url' => $imageUrl],
            ['Authorization: Key ' . $key, 'Content-Type: application/json'], 60);
        if ($body === null) return null;
        $data = json_decode($body, true);
        return $data['image']['url'] ?? $data['images'][0]['url'] ?? null;
    }

    private static function downloadBinary(string $url): ?string
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => 30,
            CURLOPT_FOLLOWLOCATION => true, CURLOPT_MAXREDIRS => 3,
        ]);
        $data = curl_exec($ch);
        $code = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        curl_close($ch);
        return ($code === 200 && !empty($data)) ? $data : null;
    }

    private static function storeBinary(string $binary, string $title, bool $transparent, string $ext = 'png'): ?array
    {
        try {
            if ($transparent) $ext = 'png';
            $base     = 'ai_' . substr(md5($title . microtime(true)), 0, 16);
            $filename = $base . '.' . $ext;
            $filepath = self::OUT_DIR . '/' . $filename;
            if (file_put_contents($filepath, $binary) === false) return null;

            $smallFilename = $base . '_sm.' . ($transparent ? 'png' : 'jpg');
            $smallPath     = self::OUT_DIR . '/' . $smallFilename;
            $smallOk       = self::createSmallVersion($filepath, $smallPath, $transparent);

            return [
                'url'       => '/uploads/covers/' . $filename,
                'url_small' => $smallOk ? '/uploads/covers/' . $smallFilename : '/uploads/covers/' . $filename,
            ];
        } catch (\Throwable $e) { error_log('[AiCoverGen] storeBinary: ' . $e->getMessage()); return null; }
    }

    private static function createSmallVersion(string $srcPath, string $dstPath, bool $transparent): bool
    {
        if (!function_exists('imagecreatetruecolor')) return false;
        try {
            $info = @getimagesize($srcPath);
            if (!$info) return false;
            [$w, $h, $imgType] = $info;
            $src = match ($imgType) {
                IMAGETYPE_PNG  => @imagecreatefrompng($srcPath),
                IMAGETYPE_JPEG => @imagecreatefromjpeg($srcPath),
                IMAGETYPE_WEBP => function_exists('imagecreatefromwebp') ? @imagecreatefromwebp($srcPath) : false,
                default        => false,
            };
            if (!$src) return false;

            // v5.4: 16:9-Crop fuer kleine Vorschau (statt quadratisch),
            //       damit das breite Format auch in der _sm-Version erhalten bleibt.
            $targetW = self::SMALL_SIZE;
            $targetH = (int)round(self::SMALL_SIZE * 9 / 16);
            $srcRatio = $w / max(1, $h);
            $dstRatio = 16 / 9;
            if ($srcRatio > $dstRatio) {
                $cropH = $h; $cropW = (int)round($h * $dstRatio);
            } else {
                $cropW = $w; $cropH = (int)round($w / $dstRatio);
            }
            $srcX = (int)(($w - $cropW) / 2);
            $srcY = (int)(($h - $cropH) / 2);

            $dst = imagecreatetruecolor($targetW, $targetH);
            if ($transparent) {
                imagealphablending($dst, false); imagesavealpha($dst, true);
                imagefilledrectangle($dst, 0, 0, $targetW, $targetH, imagecolorallocatealpha($dst, 0, 0, 0, 127));
            }
            imagecopyresampled($dst, $src, 0, 0, $srcX, $srcY, $targetW, $targetH, $cropW, $cropH);
            $ok = $transparent ? imagepng($dst, $dstPath, 6) : imagejpeg($dst, $dstPath, 88);
            imagedestroy($src); imagedestroy($dst);
            return $ok && file_exists($dstPath);
        } catch (\Throwable $e) { return false; }
    }

    private static function curlPost(string $url, array $payload, array $headers, int $timeout = 60): ?string
    {
        $r = self::curlPostWithCode($url, $payload, $headers, $timeout);
        return $r['body'];
    }

    /** Wie curlPost, gibt aber zusaetzlich HTTP-Code zurueck (fuer Modell-Fallback). */
    private static function curlPostWithCode(string $url, array $payload, array $headers, int $timeout = 60): array
    {
        $ch = curl_init($url);
        curl_setopt_array($ch, [
            CURLOPT_POST => true,
            CURLOPT_POSTFIELDS => json_encode($payload, JSON_UNESCAPED_UNICODE),
            CURLOPT_HTTPHEADER => $headers,
            CURLOPT_RETURNTRANSFER => true, CURLOPT_TIMEOUT => $timeout,
            CURLOPT_CONNECTTIMEOUT => 15, CURLOPT_SSL_VERIFYPEER => true,
        ]);
        $body = curl_exec($ch);
        $code = (int)curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $err  = curl_error($ch);
        curl_close($ch);
        if ($body === false) { error_log('[AiCoverGen] cURL: ' . $err); return ['body'=>null, 'code'=>0]; }
        return ['body'=>$body, 'code'=>$code];
    }
}
