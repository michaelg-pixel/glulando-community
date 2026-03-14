-- Community Feed Reactions: Multi-Reaction statt nur Like
-- Typen: like, fire, lightbulb, clap, target

ALTER TABLE likes ADD COLUMN reaction_type VARCHAR(12) NOT NULL DEFAULT 'like' AFTER user_id;

-- Index fuer schnelle Abfragen pro Post + Typ
ALTER TABLE likes ADD INDEX idx_likes_post_type (post_id, reaction_type);
