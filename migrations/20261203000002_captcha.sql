-- Challenges of the captcha (Admin > Settings > Captcha): one row per question shown, removed when answered or after ten minutes
CREATE TABLE IF NOT EXISTS captcha_challenges (token VARCHAR(32) NOT NULL PRIMARY KEY, answer VARCHAR(16) NOT NULL, created INT NOT NULL);
