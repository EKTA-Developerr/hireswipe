-- Ekta database (MySQL / MariaDB). Optional: the app creates all of this by itself on the first page load.
-- Import this file in phpMyAdmin only if you want to create the tables by hand.
CREATE DATABASE IF NOT EXISTS ekta CHARACTER SET utf8mb4 COLLATE utf8mb4_unicode_ci;
USE ekta;

CREATE TABLE IF NOT EXISTS users (
    seq INT AUTO_INCREMENT PRIMARY KEY, id BIGINT NOT NULL, name VARCHAR(120) NOT NULL DEFAULT '',
    phone VARCHAR(20) NULL, email VARCHAR(190) NULL, role VARCHAR(10) NULL, profile_done TINYINT(1) NOT NULL DEFAULT 0,
    created_at DATETIME NULL, data LONGTEXT NOT NULL,
    UNIQUE KEY uq_id (id), UNIQUE KEY uq_email (email), UNIQUE KEY uq_phone (phone))  ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS jobs (
    seq INT AUTO_INCREMENT PRIMARY KEY, id VARCHAR(40) NOT NULL, employer_id BIGINT NOT NULL DEFAULT 0,
    title VARCHAR(160) NOT NULL DEFAULT '', company VARCHAR(160) NOT NULL DEFAULT '', status VARCHAR(12) NOT NULL DEFAULT 'open',
    created_at INT NOT NULL DEFAULT 0, data LONGTEXT NOT NULL,
    UNIQUE KEY uq_id (id), KEY ix_employer (employer_id))  ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS otps (
    phone VARCHAR(20) NOT NULL PRIMARY KEY, expires_at INT NOT NULL DEFAULT 0, data LONGTEXT NOT NULL)  ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS resets (
    email VARCHAR(190) NOT NULL PRIMARY KEY, expires_at INT NOT NULL DEFAULT 0, data LONGTEXT NOT NULL)  ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS interviews (
    seq INT AUTO_INCREMENT PRIMARY KEY, id VARCHAR(40) NOT NULL, meeting_id VARCHAR(20) NOT NULL DEFAULT '',
    employer_id BIGINT NOT NULL DEFAULT 0, seeker_id BIGINT NOT NULL DEFAULT 0, title VARCHAR(160) NOT NULL DEFAULT '',
    start_time INT NOT NULL DEFAULT 0, status VARCHAR(20) NOT NULL DEFAULT 'scheduled', data LONGTEXT NOT NULL,
    UNIQUE KEY uq_id (id), KEY ix_meeting (meeting_id), KEY ix_employer (employer_id), KEY ix_seeker (seeker_id))  ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

