-- Expand DDNS token storage for bcrypt, Drupal 7, crypt, and other password hashes.
ALTER TABLE `ddns_token`
    MODIFY COLUMN `token` varchar(255) NOT NULL DEFAULT '';
