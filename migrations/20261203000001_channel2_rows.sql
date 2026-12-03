-- Rows of the subscribers, subscriptions and friends boxes of channel 2 (BitView's rows setting of each module)
ALTER TABLE users ADD COLUMN IF NOT EXISTS subscribers_rows int NOT NULL DEFAULT 2, ADD COLUMN IF NOT EXISTS subscriptions_rows int NOT NULL DEFAULT 2, ADD COLUMN IF NOT EXISTS friends_rows int NOT NULL DEFAULT 2;
