<?php
/**
 * glulando.de — ShoppingCategoryHelper v1.0 (25.07.2026)
 *
 * Sortiert Einkaufslisten-Positionen nach Supermarkt-Abteilung, damit man im
 * Laden nicht zwischen den Regalen hin- und herlaufen muss. Rein
 * deterministisch ueber Stichwortlisten — KEIN AI-Call, kein Zusatzkosten,
 * kein Halluzinationsrisiko. Unbekanntes landet in "Sonstiges".
 *
 * Reihenfolge der Kategorien = uebliche Laufrichtung im Supermarkt.
 * Genutzt von MealPlanService::shoppingList() (Feld 'cat').
 */

namespace Glulando\Services;

class ShoppingCategoryHelper
{
    /** Kategorien in Laufreihenfolge. */
    public const ORDER = [
        'Obst & Gemüse', 'Kühlregal', 'Fleisch & Fisch', 'Trockenware',
        'Konserven & Glas', 'Gewürze & Öl', 'Tiefkühl', 'Sonstiges',
    ];

    /** Stichwort => Kategorie. Teilstring-Match, kleingeschrieben. */
    private const MAP = [
        'Obst & Gemüse' => [
            'zucchini','tomate','gurke','paprika','zwiebel','knoblauch','karotte','möhre','salat',
            'spinat','brokkoli','blumenkohl','kartoffel','süßkartoffel','pilz','champignon','lauch',
            'sellerie','kohl','erbse','bohne','apfel','banane','beere','erdbeer','himbeer','heidelbeer',
            'zitrone','limette','orange','avocado','ingwer','kürbis','aubergine','rucola','feldsalat',
            'petersilie','schnittlauch','basilikum','minze','koriander','dill','radieschen','rote bete',
        ],
        'Kühlregal' => [
            'quark','joghurt','skyr','milch','sahne','schmand','crème','creme fraiche','butter','käse',
            'feta','mozzarella','parmesan','hüttenkäse','frischkäse','ei','eier','tofu','hummus','pesto',
        ],
        'Fleisch & Fisch' => [
            'hähnchen','huhn','pute','rind','hack','schwein','schinken','speck','wurst','salami',
            'lachs','thunfisch','fisch','garnele','kabeljau','forelle',
        ],
        'Trockenware' => [
            'nudel','pasta','spaghetti','penne','reis','couscous','bulgur','quinoa','haferflocke','hafer',
            'mehl','brot','toast','knäcke','wrap','tortilla','linse','kichererbse','nuss','mandel',
            'walnuss','cashew','samen','chia','leinsam','müsli','zucker','backpulver','hefe',
        ],
        'Konserven & Glas' => [
            'passierte tomaten','tomatenmark','dose','konserve','mais','kidneybohne','oliven',
            'kokosmilch','brühe','fond','essiggurke',
        ],
        'Gewürze & Öl' => [
            'salz','pfeffer','oregano','thymian','rosmarin','paprikapulver','curry','kurkuma','kreuzkümmel',
            'chili','zimt','muskat','senf','essig','balsamico','öl','olivenöl','rapsöl','sojasauce','honig',
        ],
        'Tiefkühl' => ['tk ','tiefkühl','gefroren','eiswürfel'],
    ];

    /** Kategorie zu einer Zutat bestimmen. */
    public static function categorize(string $name): string
    {
        $n = mb_strtolower(trim($name));
        if ($n === '') return 'Sonstiges';

        // Mehrwortige Treffer zuerst pruefen (z.B. "passierte tomaten" vor "tomate").
        foreach (self::MAP as $cat => $words) {
            foreach ($words as $w) {
                if (str_contains($w, ' ') && str_contains($n, $w)) return $cat;
            }
        }
        foreach (self::MAP as $cat => $words) {
            foreach ($words as $w) {
                if (!str_contains($w, ' ') && str_contains($n, $w)) return $cat;
            }
        }
        return 'Sonstiges';
    }

    /** Sortierindex fuer die Laufreihenfolge. */
    public static function rank(string $cat): int
    {
        $i = array_search($cat, self::ORDER, true);
        return $i === false ? count(self::ORDER) : (int)$i;
    }
}
