-- Content Linking for Scheduled Posts
-- Allows admins to link courses, webinars, VSLs to scheduled community posts

ALTER TABLE scheduled_posts
    ADD COLUMN linked_type ENUM('course','webinar','vsl') NULL DEFAULT NULL AFTER recurrence_end,
    ADD COLUMN linked_id INT UNSIGNED NULL DEFAULT NULL AFTER linked_type,
    ADD INDEX idx_linked (linked_type, linked_id);
