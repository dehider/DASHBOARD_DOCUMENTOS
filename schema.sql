USE docupanel;
CREATE TABLE IF NOT EXISTS categories (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 name VARCHAR(100) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS units (
 id INT UNSIGNED AUTO_INCREMENT PRIMARY KEY,
 category_id INT UNSIGNED NOT NULL,
 name VARCHAR(100) NOT NULL,
 UNIQUE(category_id,name),
 FOREIGN KEY(category_id) REFERENCES categories(id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS documents (
 id CHAR(36) PRIMARY KEY,
 drive_id VARCHAR(255) NOT NULL UNIQUE,
 name VARCHAR(255) NOT NULL,
 mime VARCHAR(255) NOT NULL,
 size BIGINT UNSIGNED NOT NULL,
 category_id INT UNSIGNED NOT NULL,
 unit_id INT UNSIGNED NULL,
 description TEXT,
 uploaded_by VARCHAR(200) NOT NULL,
 year SMALLINT UNSIGNED NOT NULL,
 created_at DATETIME NOT NULL DEFAULT CURRENT_TIMESTAMP,
 deleted_at DATETIME NULL,
 favorite BOOLEAN NOT NULL DEFAULT FALSE,
 FOREIGN KEY(category_id) REFERENCES categories(id),
 FOREIGN KEY(unit_id) REFERENCES units(id),
 INDEX(year,category_id,unit_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
CREATE TABLE IF NOT EXISTS drive_folders (
 path_key VARCHAR(255) PRIMARY KEY,
 drive_id VARCHAR(255) NOT NULL UNIQUE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;
INSERT IGNORE INTO categories(name) VALUES ('General'),('Administrativo'),('Académico'),('Financiero'),('Contratos'),('Otros'),('Internacionalización');
INSERT IGNORE INTO units(category_id,name) SELECT id,'ECACEN' FROM categories WHERE name='Académico';
INSERT IGNORE INTO units(category_id,name) SELECT id,'ECAPMA' FROM categories WHERE name='Académico';
INSERT IGNORE INTO units(category_id,name) SELECT id,'ECISA' FROM categories WHERE name='Académico';
INSERT IGNORE INTO units(category_id,name) SELECT id,'ECBTI' FROM categories WHERE name='Académico';
INSERT IGNORE INTO units(category_id,name) SELECT id,'ECSAH' FROM categories WHERE name='Académico';
INSERT IGNORE INTO units(category_id,name) SELECT id,'ECJP' FROM categories WHERE name='Académico';
INSERT IGNORE INTO units(category_id,name) SELECT id,'ECEDU' FROM categories WHERE name='Académico';
INSERT IGNORE INTO units(category_id,name) SELECT id,'RYC' FROM categories WHERE name='Administrativo';
INSERT IGNORE INTO units(category_id,name) SELECT id,'GTHUM' FROM categories WHERE name='Administrativo';
INSERT IGNORE INTO units(category_id,name) SELECT id,'GPIT' FROM categories WHERE name='Administrativo';
INSERT IGNORE INTO units(category_id,name) SELECT id,'DIRECCIÓN' FROM categories WHERE name='Administrativo';
INSERT IGNORE INTO units(category_id,name) SELECT id,'Eventos académicos' FROM categories WHERE name='Internacionalización';
INSERT IGNORE INTO units(category_id,name) SELECT id,'Clases espejo' FROM categories WHERE name='Internacionalización';
INSERT IGNORE INTO units(category_id,name) SELECT id,'Experiencias COIL' FROM categories WHERE name='Internacionalización';
INSERT IGNORE INTO units(category_id,name) SELECT id,'Movilidad académica' FROM categories WHERE name='Internacionalización';
INSERT IGNORE INTO units(category_id,name) SELECT id,'Cooperación internacional' FROM categories WHERE name='Internacionalización';
INSERT IGNORE INTO units(category_id,name) SELECT id,'Alianzas institucionales' FROM categories WHERE name='Internacionalización';
INSERT IGNORE INTO units(category_id,name) SELECT id,'Redes y encuentros' FROM categories WHERE name='Internacionalización';
INSERT IGNORE INTO units(category_id,name) SELECT id,'Acciones zonales y transversales' FROM categories WHERE name='Internacionalización';
