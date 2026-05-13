-- Fix all user passwords to 'password123'
UPDATE users SET password_hash = '$2y$10$YKIhgqMJqSuat9Snidkgge1rbYavmjL7EP1GG/E3C7GCPJuSEFwWi' 
WHERE email = 'admin@fraudguard.ug';

UPDATE users SET password_hash = '$2y$10$YKIhgqMJqSuat9Snidkgge1rbYavmjL7EP1GG/E3C7GCPJuSEFwWi' 
WHERE email = 'officer@fraudguard.ug';

UPDATE users SET password_hash = '$2y$10$YKIhgqMJqSuat9Snidkgge1rbYavmjL7EP1GG/E3C7GCPJuSEFwWi' 
WHERE email = 'joel@example.com';

UPDATE users SET password_hash = '$2y$10$YKIhgqMJqSuat9Snidkgge1rbYavmjL7EP1GG/E3C7GCPJuSEFwWi' 
WHERE email = 'melissa@example.com';

-- Make sure roles are correct
UPDATE users SET role = 'admin'         WHERE email = 'admin@fraudguard.ug';
UPDATE users SET role = 'fraud_officer' WHERE email = 'officer@fraudguard.ug';
UPDATE users SET role = 'customer'      WHERE email = 'joel@example.com';
UPDATE users SET role = 'customer'      WHERE email = 'melissa@example.com';

-- Make sure all accounts are active
UPDATE users SET status = 'active' WHERE email IN (
  'admin@fraudguard.ug','officer@fraudguard.ug','joel@example.com','melissa@example.com'
);