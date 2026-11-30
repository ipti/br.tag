// Gera seed/fixtures.sql: dados 100% fictícios, determinísticos (mesma semente => mesmo arquivo).
// Nada daqui vem de pessoa real. Uso: npm run seed:generate (dentro de tests/e2e).
import { faker as base, fakerPT_BR as faker } from '@faker-js/faker';
import { readFileSync, writeFileSync } from 'node:fs';
import { fileURLToPath } from 'node:url';
import { dirname, join } from 'node:path';

const here = dirname(fileURLToPath(import.meta.url));
const ids = JSON.parse(readFileSync(join(here, 'ids.json'), 'utf8'));
faker.seed(20260101);
base.seed(20260101);

const BACKSLASH = String.fromCharCode(92);
const escapeSql = (s) => s.split(BACKSLASH).join(BACKSLASH + BACKSLASH).split("'").join("''");
const q = (v) => (v === null ? 'NULL' : typeof v === 'number' ? String(v) : `'${escapeSql(String(v))}'`);
const insert = (table, row) =>
  `INSERT INTO \`${table}\` (${Object.keys(row).map((c) => `\`${c}\``).join(', ')}) VALUES (${Object.values(row).map(q).join(', ')});`;
const date = () => {
  const d = faker.date.birthdate({ min: 7, max: 12, mode: 'age', refDate: '2026-02-01' });
  return `${String(d.getUTCDate()).padStart(2, '0')}/${String(d.getUTCMonth() + 1).padStart(2, '0')}/${d.getUTCFullYear()}`;
};

const out = [
  '-- GERADO por seed/generate-fixtures.mjs. Não edite à mão. Dados fictícios.',
  'SET NAMES utf8mb4;',
  'SET FOREIGN_KEY_CHECKS = 0;',
  'SET @uf = (SELECT id FROM edcenso_uf WHERE acronym = \'PE\' LIMIT 1);',
  'SET @city = (SELECT id FROM edcenso_city WHERE edcenso_uf_fk = @uf ORDER BY id LIMIT 1);',
  'SET @district = (SELECT id FROM edcenso_district WHERE edcenso_city_fk = @city ORDER BY id LIMIT 1);',
];

// A migration 3.15.26 cria a flag do MACETE desativada: liga aqui para a suíte cobrir a página.
out.push("UPDATE feature_flags SET active = 1 WHERE feature_name = 'TASK_MACETE';");

// Escola
out.push(
  `INSERT INTO school_identification (inep_id, name, situation, cep, address, address_number, address_neighborhood, edcenso_uf_fk, edcenso_city_fk, edcenso_district_fk, administrative_dependence, location, register_type) VALUES (${q(ids.schoolInep)}, ${q(ids.schoolName)}, 1, '50000000', ${q(faker.location.street())}, '100', ${q('Centro')}, @uf, @city, @district, 3, 1, '00');`,
  `INSERT INTO school_structure (school_inep_id_fk) VALUES (${q(ids.schoolInep)});`,
  `INSERT INTO school_configuration (school_inep_id_fk, morning_initial, morning_final, exam1, exam2, exam3, exam4) VALUES (${q(ids.schoolInep)}, '07:30:00', '11:30:00', 1, 1, 1, 1);`,
);

// Turma (1º ano do fundamental, ano letivo fixo)
out.push(
  insert('classroom', {
    id: ids.classroomId,
    school_inep_fk: ids.schoolInep,
    name: '1º Ano A',
    initial_hour: '07',
    initial_minute: '30',
    final_hour: '11',
    final_minute: '30',
    week_days_sunday: 0,
    week_days_monday: 1,
    week_days_tuesday: 1,
    week_days_wednesday: 1,
    week_days_thursday: 1,
    week_days_friday: 1,
    week_days_saturday: 0,
    assistance_type: 0,
    edcenso_stage_vs_modality_fk: '14',
    school_year: ids.year,
    turn: 'M',
  }),
);

// Alunos e matrículas
for (let i = 0; i < 5; i++) {
  const id = ids.studentId + i;
  out.push(
    insert('student_identification', {
      school_inep_id_fk: ids.schoolInep,
      id,
      name: faker.person.fullName(),
      birthday: date(),
      sex: i % 2 === 0 ? 1 : 2,
      color_race: 0,
      filiation: 0,
      nationality: 1,
      edcenso_nation_fk: 76,
      edcenso_uf_fk: null,
      deficiency: 0,
      send_year: ids.year,
      // responsável do primeiro aluno: o portal dos pais (schoolreport) entra por CPF do responsável e senha
      // com as iniciais do nome dele. CPF de exemplo conhecido, fictício; iniciais "MTS".
      ...(i === 0 ? { responsable: 2, responsable_name: 'Maria Teste Souza', responsable_cpf: ids.guardianCpf } : {}),
    }),
    `INSERT INTO student_documents_and_address (school_inep_id_fk, id, residence_zone) VALUES (${q(ids.schoolInep)}, ${id}, 1);`,
    insert('student_enrollment', {
      school_inep_id_fk: ids.schoolInep,
      student_fk: id,
      classroom_fk: ids.classroomId,
      id: ids.enrollmentId + i,
      edcenso_stage_vs_modality_fk: '14',
      status: 1,
    }),
  );
}

// Professor
out.push(
  insert('instructor_identification', {
    school_inep_id_fk: ids.schoolInep,
    id: ids.instructorId,
    name: faker.person.fullName(),
    birthday_date: '15/03/1985',
    sex: 2,
    color_race: 0,
    nationality: 1,
    edcenso_nation_fk: 76,
    deficiency: 0,
  }),
  `INSERT INTO instructor_documents_and_address (school_inep_id_fk, id) VALUES (${q(ids.schoolInep)}, ${ids.instructorId});`,
  insert('instructor_teaching_data', {
    school_inep_id_fk: ids.schoolInep,
    instructor_fk: ids.instructorId,
    classroom_id_fk: ids.classroomId,
    role: 1,
  }),
);

out.push('SET FOREIGN_KEY_CHECKS = 1;', '');
writeFileSync(join(here, 'fixtures.sql'), out.join('\n'));
console.log(`fixtures.sql: ${out.length} linhas`);
