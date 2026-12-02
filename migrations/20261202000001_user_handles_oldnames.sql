-- Former display names (users_oldnames) become user_handles with alias_type -1
INSERT INTO user_handles (alias, alias_type, user_id, featured) SELECT o.displayname, -1, u.id, 0 FROM users_oldnames o INNER JOIN users u ON u.username = o.username WHERE NOT EXISTS (SELECT 1 FROM user_handles x WHERE x.alias = o.displayname AND x.alias_type = -1 AND x.user_id = u.id);
