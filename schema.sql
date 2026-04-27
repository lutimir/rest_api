-- =============================================
-- Nová databázová schéma podľa ER diagramu
-- Spustiť v phpMyAdmin → záložka SQL
-- =============================================

-- =============================================

SET FOREIGN_KEY_CHECKS = 0;

-- Tabuľka krajín (číselník)
CREATE TABLE countries (
    id INT(11) AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(100) NOT NULL,
    code VARCHAR(3) DEFAULT NULL,
    UNIQUE KEY unique_name (name)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabuľka olympijských hier
CREATE TABLE olympic_games (
    id INT(11) AUTO_INCREMENT PRIMARY KEY,
    year VARCHAR(4) NOT NULL,
    city VARCHAR(100) NOT NULL,
    type ENUM('LOH','ZOH') NOT NULL,
    country_id INT(11) NOT NULL,
    UNIQUE KEY unique_games (type, year),
    CONSTRAINT fk_games_country
        FOREIGN KEY (country_id) REFERENCES countries(id)
        ON DELETE RESTRICT ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabuľka športovcov
CREATE TABLE athletes (
    id INT(11) AUTO_INCREMENT PRIMARY KEY,
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(100) NOT NULL,
    birth_date DATE DEFAULT NULL,
    birth_place VARCHAR(150) DEFAULT NULL,
    birth_country_id INT(11) DEFAULT NULL,
    death_date DATE DEFAULT NULL,
    death_place VARCHAR(150) DEFAULT NULL,
    death_country_id INT(11) DEFAULT NULL,
    CONSTRAINT fk_athlete_birth_country
        FOREIGN KEY (birth_country_id) REFERENCES countries(id)
        ON DELETE SET NULL ON UPDATE CASCADE,
    CONSTRAINT fk_athlete_death_country
        FOREIGN KEY (death_country_id) REFERENCES countries(id)
        ON DELETE SET NULL ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabuľka disciplín
CREATE TABLE disciplines (
    id INT(11) AUTO_INCREMENT PRIMARY KEY,
    name VARCHAR(150) NOT NULL,
    category VARCHAR(50) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Tabuľka typov medailí / umiestnení
CREATE TABLE medal_types (
    id INT(11) AUTO_INCREMENT PRIMARY KEY,
    placing INT(11) NOT NULL,
    name VARCHAR(50) NOT NULL,
    description VARCHAR(100) DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- Asociatívna tabuľka medailí (many-to-many: athlete <-> olympic_games)
CREATE TABLE athlete_medals (
    id INT(11) AUTO_INCREMENT PRIMARY KEY,
    athlete_id INT(11) NOT NULL,
    olympic_games_id INT(11) NOT NULL,
    discipline_id INT(11) NOT NULL,
    medal_type_id INT(11) NOT NULL,
    CONSTRAINT fk_medal_athlete
        FOREIGN KEY (athlete_id) REFERENCES athletes(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_medal_games
        FOREIGN KEY (olympic_games_id) REFERENCES olympic_games(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_medal_discipline
        FOREIGN KEY (discipline_id) REFERENCES disciplines(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    CONSTRAINT fk_medal_type
        FOREIGN KEY (medal_type_id) REFERENCES medal_types(id)
        ON DELETE CASCADE ON UPDATE CASCADE,
    UNIQUE KEY unique_medal (athlete_id, olympic_games_id, discipline_id, medal_type_id)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

-- =============================================
-- Tabuľky pre používateľov (ak ešte neexistujú)
-- =============================================

CREATE TABLE IF NOT EXISTS users (
    id INT AUTO_INCREMENT PRIMARY KEY,
    first_name VARCHAR(100) NOT NULL,
    last_name VARCHAR(100) NOT NULL,
    email VARCHAR(200) NOT NULL,
    password_hash VARCHAR(255) DEFAULT NULL,
    google_id VARCHAR(255) DEFAULT NULL,
    totp_secret VARCHAR(64) DEFAULT NULL,
    created_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    UNIQUE KEY unique_email (email)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS login_history (
    id INT AUTO_INCREMENT PRIMARY KEY,
    user_id INT NOT NULL,
    login_at DATETIME DEFAULT CURRENT_TIMESTAMP,
    method ENUM('local','google') NOT NULL,
    CONSTRAINT fk_history_user
        FOREIGN KEY (user_id) REFERENCES users(id)
        ON DELETE CASCADE ON UPDATE CASCADE
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET FOREIGN_KEY_CHECKS = 1;
