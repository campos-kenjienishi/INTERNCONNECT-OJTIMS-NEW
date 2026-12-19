ALTER TABLE students
    ADD COLUMN ojt_status VARCHAR(20) NOT NULL DEFAULT 'ongoing',
    ADD COLUMN ojt_period_start SMALLINT UNSIGNED NULL,
    ADD COLUMN ojt_period_end SMALLINT UNSIGNED NULL,
    ADD COLUMN ojt_semester VARCHAR(20) NULL,
    ADD COLUMN ojt_completed_at TIMESTAMP NULL DEFAULT NULL,
    ADD COLUMN ojt_completed_by BIGINT UNSIGNED NULL,
    ADD INDEX students_ojt_status_index (ojt_status);

START TRANSACTION;

UPDATE students
SET ojt_period_start = CASE
        WHEN school_year_start REGEXP '^[0-9]{4}$'
         AND school_year_end REGEXP '^[0-9]{4}$'
         AND CAST(school_year_start AS UNSIGNED) BETWEEN 2000 AND 2200
         AND CAST(school_year_end AS UNSIGNED) = CAST(school_year_start AS UNSIGNED) + 1
        THEN CAST(school_year_start AS UNSIGNED) ELSE NULL END,
    ojt_period_end = CASE
        WHEN school_year_start REGEXP '^[0-9]{4}$'
         AND school_year_end REGEXP '^[0-9]{4}$'
         AND CAST(school_year_start AS UNSIGNED) BETWEEN 2000 AND 2200
         AND CAST(school_year_end AS UNSIGNED) = CAST(school_year_start AS UNSIGNED) + 1
        THEN CAST(school_year_end AS UNSIGNED) ELSE NULL END,
    ojt_semester = semester
WHERE ojt_status = 'ongoing'
  AND ojt_period_start IS NULL
  AND ojt_period_end IS NULL
  AND ojt_completed_at IS NULL;

SET @ojt_lifecycle_batch = (SELECT COALESCE(MAX(batch), 0) + 1 FROM migrations);

INSERT INTO migrations (migration, batch)
SELECT '2026_12_20_000001_add_student_ojt_lifecycle', @ojt_lifecycle_batch
WHERE NOT EXISTS (
    SELECT 1 FROM migrations
    WHERE migration = '2026_12_20_000001_add_student_ojt_lifecycle'
);

COMMIT;
