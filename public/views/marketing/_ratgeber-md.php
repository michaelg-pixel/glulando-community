<?php
/**
 * glulando.de — Ratgeber Markdown-Renderer (Shared Partial) v1.0
 *
 * Identischer, sicherer Markdown→HTML-Renderer wie in ratgeber.php, hier als
 * wiederverwendbares Partial für die Silo-Pillar-Seite (ratgeber-silo.php).
 * function_exists-Guards verhindern Redefinition, falls beide je zusammen
 * geladen würden. ratgeber.php bleibt unverändert (eigene Inline-Kopie).
 */

if (!function_exists('ratgeber_slug')) {
    function ratgeber_slug(string $s): string {
        $s = mb_strtolower(strip_tags($s));
        $s = strtr($s, ['ä'=>'ae','ö'=>'oe','ü'=>'ue','ß'=>'ss']);
        return trim(preg_replace('/[^a-z0-9]+/', '-', $s), '-');
    }
}

if (!function_exists('ratgeber_inline')) {
    function ratgeber_inline(string $s): string {
        $s = htmlspecialchars($s, ENT_QUOTES, 'UTF-8');
        $s = preg_replace('/\*\*(.+?)\*\*/', '<strong>$1</strong>', $s);
        $s = preg_replace_callback('/\[([^\]]+)\]\(([^)]+)\)/', function($m){
            $url = $m[2];
            $rel = (strpos($url, '/') === 0) ? '' : ' rel="noopener"';
            return '<a href="' . $url . '"' . $rel . '>' . $m[1] . '</a>';
        }, $s);
        return $s;
    }
}

if (!function_exists('ratgeber_md')) {
    function ratgeber_md(string $md): string {
        $lines = preg_split('/\R/', $md);
        $html = ''; $inUl = false; $inTable = false; $tableRows = [];

        $flushTable = function() use (&$html, &$tableRows, &$inTable) {
            if (!$tableRows) { $inTable = false; return; }
            $html .= '<div class="rg-tablewrap"><table class="rg-table">';
            foreach ($tableRows as $i => $row) {
                $cells = array_map('trim', explode('|', trim($row, '| ')));
                if ($i === 1 && preg_match('/^[\s\-:|]+$/', $row)) continue;
                $tag = ($i === 0) ? 'th' : 'td';
                $html .= '<tr>';
                foreach ($cells as $c) $html .= "<{$tag}>" . ratgeber_inline($c) . "</{$tag}>";
                $html .= '</tr>';
            }
            $html .= '</table></div>';
            $tableRows = []; $inTable = false;
        };

        foreach ($lines as $line) {
            $t = rtrim($line);

            if (strpos($t, '|') !== false && substr_count($t, '|') >= 2) {
                if ($inUl) { $html .= '</ul>'; $inUl = false; }
                $inTable = true; $tableRows[] = $t; continue;
            } elseif ($inTable) {
                $flushTable();
            }

            if ($t === '') { if ($inUl) { $html .= '</ul>'; $inUl = false; } continue; }

            if (preg_match('/^### (.+)/', $t, $m)) {
                if ($inUl) { $html .= '</ul>'; $inUl = false; }
                $html .= '<h3 id="' . ratgeber_slug($m[1]) . '">' . ratgeber_inline($m[1]) . '</h3>'; continue;
            }
            if (preg_match('/^## (.+)/', $t, $m)) {
                if ($inUl) { $html .= '</ul>'; $inUl = false; }
                $html .= '<h2 id="' . ratgeber_slug($m[1]) . '">' . ratgeber_inline($m[1]) . '</h2>'; continue;
            }
            if (preg_match('/^# (.+)/', $t)) { continue; } // H1 separat oben gerendert

            if (preg_match('/^[-*] (.+)/', $t, $m)) {
                if (!$inUl) { $html .= '<ul class="rg-ul">'; $inUl = true; }
                $html .= '<li>' . ratgeber_inline($m[1]) . '</li>'; continue;
            }

            if ($inUl) { $html .= '</ul>'; $inUl = false; }
            $html .= '<p>' . ratgeber_inline($t) . '</p>';
        }
        if ($inTable) $flushTable();
        if ($inUl) $html .= '</ul>';
        return $html;
    }
}
