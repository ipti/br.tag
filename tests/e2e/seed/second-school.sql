-- Seed complementar opcional e idempotente para o smoke cross-tenant (`tests/acceptance/R4ClassroomAccessSmoke.py`, #1429).
-- Uso na stack descartável:
--   scripts/e2e-stack.sh up && scripts/e2e-stack.sh seed
--   docker exec -i <mysql-e2e> mysql -u root -p<senha> <db> < tests/e2e/seed/second-school.sql
--   TAG_OTHER_SCHOOL_CLASSROOM_ID=9002 TAG_OTHER_SCHOOL_ENROLLMENT_ID=9099 python3 tests/acceptance/R4ClassroomAccessSmoke.py

SET @uf = (SELECT edcenso_uf_fk FROM school_identification WHERE inep_id = '29999901' LIMIT 1);
SET @city = (SELECT edcenso_city_fk FROM school_identification WHERE inep_id = '29999901' LIMIT 1);
SET @district = (SELECT edcenso_district_fk FROM school_identification WHERE inep_id = '29999901' LIMIT 1);
SET @nation = (SELECT edcenso_nation_fk FROM student_identification WHERE id = 9001 LIMIT 1);

INSERT IGNORE INTO school_identification (
    inep_id, name, situation, cep, address, address_number, address_neighborhood,
    edcenso_uf_fk, edcenso_city_fk, edcenso_district_fk, administrative_dependence, location, register_type
) VALUES (
    '29999902', 'Escola Secundária Smoke E2E', 1, '50000000', 'Rua Secundária', '200', 'Centro',
    @uf, @city, @district, 3, 1, '00'
);

INSERT IGNORE INTO classroom (
    id, calendar_fk, school_inep_fk, name, initial_hour, initial_minute, final_hour, final_minute,
    week_days_sunday, week_days_monday, week_days_tuesday, week_days_wednesday,
    week_days_thursday, week_days_friday, week_days_saturday,
    assistance_type, edcenso_stage_vs_modality_fk, school_year, turn
) VALUES (
    9002, 9001, '29999902', 'Turma Outra Escola Smoke', '07', '30', '11', '30',
    0, 1, 1, 1, 1, 1, 0,
    0, '14', 2026, 'M'
);

INSERT IGNORE INTO student_identification (
    id, school_inep_id_fk, name, birthday, sex, color_race, filiation, nationality, edcenso_nation_fk, deficiency, send_year
) VALUES (
    9099, '29999902', 'Aluno Outra Escola Smoke', '01/01/2016', 1, 0, 0, 1, @nation, 0, 2026
);

INSERT IGNORE INTO student_enrollment (
    id, school_inep_id_fk, student_fk, classroom_fk, edcenso_stage_vs_modality_fk, status
) VALUES (
    9099, '29999902', 9099, 9002, '14', 1
);
