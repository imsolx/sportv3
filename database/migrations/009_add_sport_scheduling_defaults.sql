-- Existing events retain NULL defaults. Existing matches and scoring rules are untouched.
ALTER TABLE tournament_sports
    ADD COLUMN IF NOT EXISTS default_match_duration_minutes SMALLINT UNSIGNED NULL
        CHECK (default_match_duration_minutes BETWEEN 1 AND 1440),
    ADD COLUMN IF NOT EXISTS default_match_break_minutes SMALLINT UNSIGNED NULL
        CHECK (default_match_break_minutes BETWEEN 0 AND 1440);
