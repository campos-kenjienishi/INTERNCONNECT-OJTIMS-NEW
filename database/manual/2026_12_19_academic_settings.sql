CREATE TABLE IF NOT EXISTS academic_periods (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    year_start SMALLINT UNSIGNED NOT NULL,
    year_end SMALLINT UNSIGNED NOT NULL,
    semester VARCHAR(20) NOT NULL,
    is_open TINYINT(1) NOT NULL DEFAULT 0,
    is_default TINYINT(1) NOT NULL DEFAULT 0,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    UNIQUE KEY academic_periods_year_start_semester_unique (year_start, semester)
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @academic_sql = IF(
    EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'students' AND COLUMN_NAME = 'academic_period_id'),
    'SELECT ''students.academic_period_id already exists'' AS migration_status',
    'ALTER TABLE students ADD COLUMN academic_period_id BIGINT UNSIGNED NULL'
);
PREPARE academic_stmt FROM @academic_sql;
EXECUTE academic_stmt;
DEALLOCATE PREPARE academic_stmt;

SET @academic_sql = IF(
    EXISTS(SELECT 1 FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'students' AND COLUMN_NAME = 'semester'),
    'SELECT ''students.semester already exists'' AS migration_status',
    'ALTER TABLE students ADD COLUMN semester VARCHAR(20) NULL'
);
PREPARE academic_stmt FROM @academic_sql;
EXECUTE academic_stmt;
DEALLOCATE PREPARE academic_stmt;

SET @academic_sql = IF(
    EXISTS(SELECT 1 FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'students' AND COLUMN_NAME = 'academic_period_id' AND REFERENCED_TABLE_NAME = 'academic_periods'),
    'SELECT ''Student period foreign key already exists'' AS migration_status',
    'ALTER TABLE students ADD CONSTRAINT students_academic_period_id_foreign FOREIGN KEY (academic_period_id) REFERENCES academic_periods(id) ON DELETE RESTRICT'
);
PREPARE academic_stmt FROM @academic_sql;
EXECUTE academic_stmt;
DEALLOCATE PREPARE academic_stmt;

CREATE TABLE IF NOT EXISTS guisis_program_mappings (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    source_value VARCHAR(255) NOT NULL,
    course_id BIGINT UNSIGNED NOT NULL,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL,
    UNIQUE KEY guisis_program_mappings_source_value_unique (source_value),
    CONSTRAINT guisis_program_mappings_course_id_foreign FOREIGN KEY (course_id) REFERENCES courses(id) ON DELETE RESTRICT
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

CREATE TABLE IF NOT EXISTS academic_year_rollovers (
    id BIGINT UNSIGNED NOT NULL AUTO_INCREMENT PRIMARY KEY,
    from_year_start SMALLINT UNSIGNED NOT NULL,
    to_year_start SMALLINT UNSIGNED NOT NULL,
    semester VARCHAR(20) NOT NULL,
    coordinator_user_id BIGINT UNSIGNED NULL,
    archived_class_count INT UNSIGNED NOT NULL DEFAULT 0,
    unlinked_moa_count INT UNSIGNED NOT NULL DEFAULT 0,
    snapshot JSON NOT NULL,
    created_at TIMESTAMP NULL DEFAULT NULL,
    updated_at TIMESTAMP NULL DEFAULT NULL
) ENGINE=InnoDB DEFAULT CHARSET=utf8mb4 COLLATE=utf8mb4_unicode_ci;

SET @academic_batch = (SELECT COALESCE(MAX(batch), 0) + 1 FROM migrations);

INSERT INTO migrations (migration, batch)
SELECT '2026_12_17_000001_add_academic_periods_and_guisis_program_mappings', @academic_batch
WHERE NOT EXISTS (SELECT 1 FROM migrations WHERE migration = '2026_12_17_000001_add_academic_periods_and_guisis_program_mappings')
AND (SELECT COUNT(*) FROM information_schema.TABLES WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME IN ('academic_periods', 'guisis_program_mappings')) = 2
AND (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'students' AND COLUMN_NAME IN ('academic_period_id', 'semester')) = 2
AND EXISTS (SELECT 1 FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'students' AND COLUMN_NAME = 'academic_period_id' AND REFERENCED_TABLE_NAME = 'academic_periods')
AND EXISTS (SELECT 1 FROM information_schema.KEY_COLUMN_USAGE WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'guisis_program_mappings' AND COLUMN_NAME = 'course_id' AND REFERENCED_TABLE_NAME = 'courses');

INSERT INTO migrations (migration, batch)
SELECT '2026_12_19_000001_create_academic_year_rollovers_table', @academic_batch
WHERE NOT EXISTS (SELECT 1 FROM migrations WHERE migration = '2026_12_19_000001_create_academic_year_rollovers_table')
AND (SELECT COUNT(*) FROM information_schema.COLUMNS WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'academic_year_rollovers' AND COLUMN_NAME IN ('id', 'from_year_start', 'to_year_start', 'semester', 'coordinator_user_id', 'archived_class_count', 'unlinked_moa_count', 'snapshot', 'created_at', 'updated_at')) = 10;

SELECT migration, batch
FROM migrations
WHERE migration IN (
    '2026_12_17_000001_add_academic_periods_and_guisis_program_mappings',
    '2026_12_19_000001_create_academic_year_rollovers_table'
);

SELECT TABLE_NAME
FROM information_schema.TABLES
WHERE TABLE_SCHEMA = DATABASE()
AND TABLE_NAME IN ('academic_periods', 'guisis_program_mappings', 'academic_year_rollovers');

SELECT COLUMN_NAME
FROM information_schema.COLUMNS
WHERE TABLE_SCHEMA = DATABASE() AND TABLE_NAME = 'students'
AND COLUMN_NAME IN ('academic_period_id', 'semester');
