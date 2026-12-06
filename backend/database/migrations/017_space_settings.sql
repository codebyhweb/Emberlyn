-- ============================================================
-- Emberlyn — Phase 17: Space settings (creator-configurable details)
-- The creator can set the space anniversary date (used by the
-- dashboard "days together" card) and rename the space.
-- ============================================================

USE emberlyn;

ALTER TABLE spaces
    ADD COLUMN anniversary_date DATE NULL AFTER pair_id;
