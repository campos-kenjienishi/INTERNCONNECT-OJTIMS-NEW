SELECT u.full_name, s.id AS student_id, s.studentNum, s.course,
       s.ojt_status, s.school_year_start AS profile_year_start,
       s.school_year_end AS profile_year_end, s.semester AS profile_semester,
       s.ojt_period_start, s.ojt_period_end, s.ojt_semester,
       s.class_id, c.school_year_start AS class_year_start,
       c.school_year_end AS class_year_end, c.semester AS class_semester
FROM students s
JOIN users u ON u.id = s.user_id
LEFT JOIN classes c ON c.id = s.class_id
WHERE u.role = 0
ORDER BY s.ojt_period_start DESC, s.ojt_semester, s.course, u.full_name;
