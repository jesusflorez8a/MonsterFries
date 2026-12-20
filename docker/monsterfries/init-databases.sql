-- One database per Monster Fries branch, so branches never share sales, expenses or cash-ups.
CREATE DATABASE IF NOT EXISTS ospos_sangil CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci;
CREATE DATABASE IF NOT EXISTS ospos_barbosa CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_520_ci;

GRANT ALL PRIVILEGES ON ospos_sangil.* TO 'admin'@'%';
GRANT ALL PRIVILEGES ON ospos_barbosa.* TO 'admin'@'%';
FLUSH PRIVILEGES;
