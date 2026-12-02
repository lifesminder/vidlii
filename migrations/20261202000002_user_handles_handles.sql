-- The legacy handles table doesn't exist in this database, so there is nothing to copy (no-op kept so the migration order stays stable)
DELETE FROM user_handles WHERE 1 = 0;
