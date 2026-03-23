<?php
/**
 * glulando — Help Center Controller v1.0
 * Docs-Artikel für Admins mit Kategorien und Suche.
 * Die KI-Bubble greift via RAG automatisch auf diese Inhalte zu.
 */

namespace Glulando\Controllers;

use Glulando\Core\Controller;

class HelpCenterController extends Controller
{
    private array $categories = [
        'erste-schritte'  => ['label' => 'Erste Schritte',  'icon' => '🚀', 'color' => '#3B82F6'],
        'credits'         => ['label' => 'Credits & Zahlung','icon' => '💎', 'color' => '#8B5CF6'],
        'ki-features'     => ['label' => 'KI-Features',     'icon' => '🤖', 'color' => '#10B981'],
        'integrationen'   => ['label' => 'Integrationen',   'icon' => '🔌', 'color' => '#F59E0B'],
        'community'       => ['label' => 'Community',       'icon' => '🏠', 'color' => '#EC4899'],
        'funnels'         => ['label' => 'Funnels',         'icon' => '🔄', 'color' => '#EF4444'],
    ];

    /** GET /admin/help/articles — alle Artikel + Kategorien */
    public function index(array $params = []): void
    {
        $cat = $_GET['category'] ?? null;
        $sql = "SELECT id, category, title, slug, summary, icon, views, sort_order
                FROM help_articles WHERE is_published = 1";
        $p = [];

        if ($cat && isset($this->categories[$cat])) {
            $sql .= " AND category = ?";
            $p[] = $cat;
        }

        $sql .= " ORDER BY category, sort_order, title";
        $articles = $this->db->query($sql, $p);

        // Counts pro Kategorie
        $counts = $this->db->query(
            "SELECT category, COUNT(*) as cnt FROM help_articles WHERE is_published = 1 GROUP BY category"
        );
        $countMap = [];
        foreach ($counts as $c) $countMap[$c->category] = (int)$c->cnt;

        $cats = [];
        foreach ($this->categories as $key => $meta) {
            $cats[] = array_merge($meta, ['key' => $key, 'count' => $countMap[$key] ?? 0]);
        }

        $this->json(['categories' => $cats, 'articles' => $articles]);
    }

    /** GET /admin/help/articles/{slug} — einzelner Artikel */
    public function show(array $params = []): void
    {
        $slug = $params['slug'] ?? '';
        $article = $this->db->queryOne(
            "SELECT * FROM help_articles WHERE slug = ? AND is_published = 1", [$slug]
        );
        if (!$article) { $this->json(['error' => 'Artikel nicht gefunden'], 404); return; }

        // Views zählen
        $this->db->execute("UPDATE help_articles SET views = views + 1 WHERE id = ?", [$article->id]);

        // Verwandte Artikel (gleiche Kategorie)
        $related = $this->db->query(
            "SELECT id, title, slug, summary, icon FROM help_articles
             WHERE category = ? AND id != ? AND is_published = 1
             ORDER BY sort_order LIMIT 3",
            [$article->category, $article->id]
        );

        $catMeta = $this->categories[$article->category] ?? ['label' => $article->category, 'icon' => '📄', 'color' => '#6B7280'];

        $this->json(['article' => $article, 'related' => $related, 'category_meta' => $catMeta]);
    }

    /** GET /admin/help/search?q=... — Volltextsuche */
    public function search(array $params = []): void
    {
        $q = trim($_GET['q'] ?? '');
        if (strlen($q) < 2) { $this->json(['articles' => []]); return; }

        $articles = $this->db->query(
            "SELECT id, category, title, slug, summary, icon, views,
                    MATCH(title, summary, content) AGAINST(? IN NATURAL LANGUAGE MODE) AS relevance
             FROM help_articles
             WHERE is_published = 1 AND MATCH(title, summary, content) AGAINST(? IN NATURAL LANGUAGE MODE)
             ORDER BY relevance DESC LIMIT 10",
            [$q, $q]
        );

        // Fallback: LIKE-Suche wenn Fulltext nichts findet
        if (empty($articles)) {
            $like = '%' . $q . '%';
            $articles = $this->db->query(
                "SELECT id, category, title, slug, summary, icon, views
                 FROM help_articles
                 WHERE is_published = 1 AND (title LIKE ? OR summary LIKE ? OR content LIKE ?)
                 ORDER BY sort_order LIMIT 10",
                [$like, $like, $like]
            );
        }

        $this->json(['articles' => $articles, 'query' => $q]);
    }

    /** GET /admin/help/popular — meistgelesene Artikel */
    public function popular(array $params = []): void
    {
        $articles = $this->db->query(
            "SELECT id, category, title, slug, summary, icon, views
             FROM help_articles WHERE is_published = 1
             ORDER BY views DESC LIMIT 5"
        );
        $this->json(['articles' => $articles]);
    }
}
