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

// Situações da turma (a coluna `classroom.classroom_status` tem DEFAULT 2 e FK para esta tabela; sem as linhas o cadastro
// de turma falha com a FK) e as etapas que a escola oferece (o select de etapa do formulário de turma lê `school_stages`):
// 1º, 2º e 3º ano do fundamental (ids 14, 15 e 16 do Censo).
out.push(
  insert('classroom_status', { id: 1, name: 'Ativa' }),
  insert('classroom_status', { id: 2, name: 'Inativa' }),
);
for (const stageId of [14, 15, 16]) {
  out.push(insert('school_stages', { school_fk: ids.schoolInep, edcenso_stage_vs_modality_fk: stageId }));
}

// Calendário escolar do ano letivo (a turma depende dele para a frequência e o diário)
out.push(
  insert('calendar', {
    id: ids.calendarId,
    title: 'Calendário Escolar 2026',
    start_date: '2026-02-01',
    end_date: '2026-12-18',
    school_year: ids.year,
  }),
);

// Turma (1º ano do fundamental, ano letivo fixo)
out.push(
  insert('classroom', {
    id: ids.classroomId,
    calendar_fk: ids.calendarId,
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

// Quadro de horário de março de 2026 (passado em relação ao relógio do projeto): terças e quintas, 2 aulas por dia.
// Mesma convenção do TimesheetController: week = semana ISO (date 'W'), week_day = date 'w' (terça 2, quinta 4).
const isoWeek = (y, m, d) => {
  const t = new Date(Date.UTC(y, m - 1, d));
  t.setUTCDate(t.getUTCDate() + 4 - (t.getUTCDay() || 7));
  const jan1 = Date.UTC(t.getUTCFullYear(), 0, 1);
  return Math.ceil(((t - jan1) / 86400000 + 1) / 7);
};
let scheduleId = ids.scheduleId;
for (const day of [3, 5, 10, 12, 17, 19, 24, 26]) {
  for (const lesson of [1, 2]) {
    out.push(
      insert('schedule', {
        id: scheduleId++,
        discipline_fk: 3,
        classroom_fk: ids.classroomId,
        day,
        month: 3,
        year: ids.year,
        week: isoWeek(ids.year, 3, day),
        week_day: new Date(Date.UTC(ids.year, 2, day)).getUTCDay(),
        schedule: lesson,
        turn: 'M',
        unavailable: 0,
      }),
    );
  }
}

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

// Matriz curricular do 1º ano (etapa 14, ano fixo) e uma nota: a ata de desempenho (schoolreport/forms/ataSchoolPerformance)
// só monta a tabela de notas quando a turma tem disciplinas na matriz; sem nota lançada ela cobre também o caminho "sem resultado".
// Disciplinas do Censo: 3 = Matemática, 5 = Ciências.
for (const disciplineId of [3, 5]) {
  out.push(
    insert('curricular_matrix', { stage_fk: 14, discipline_fk: disciplineId, workload: 200, credits: 5, school_year: ids.year }),
  );
}
out.push(
  insert('grade_results', {
    enrollment_fk: ids.enrollmentId,
    discipline_fk: 3,
    grade_1: 8,
    final_media: 8,
    situation: 'Aprovado',
  }),
);

// Cardápio (foods/reports/foodMenuReport): um cardápio de segunda a sexta com uma refeição e um componente.
out.push(
  insert('food_public_target', { id: ids.foodPublicTargetId, name: 'Alunos do ensino fundamental' }),
  insert('food_meal_type', { id: ids.foodMealTypeId, description: 'Lanche da manhã' }),
  insert('food_menu', {
    id: ids.foodMenuId,
    description: 'Cardápio Teste E2E',
    start_date: '2026-02-02',
    final_date: '2026-02-06',
    include_saturday: 0,
    week: '1',
  }),
  insert('food_menu_vs_food_public_target', { food_menu_fk: ids.foodMenuId, food_public_target_fk: ids.foodPublicTargetId }),
  insert('food_menu_vs_edcenso_stage_vs_modality', { edcenso_stage_vs_modality_fk: 14, food_menu_fk: ids.foodMenuId }),
  insert('food_menu_meal', {
    id: ids.foodMenuMealId,
    description: 'Lanche da manhã',
    sequence: 1,
    food_meal_type_fk: ids.foodMealTypeId,
    monday: 1,
    tuesday: 1,
    wednesday: 1,
    thursday: 1,
    friday: 1,
    food_menuId: ids.foodMenuId,
    meal_time: '09:30:00',
    turn: 'M',
  }),
  insert('food_menu_meal_component', { description: 'Pão com ovo', food_menu_mealId: ids.foodMenuMealId }),
);

// Cotação do almoxarifado (inventory/quotation/report): um item cotado por dois fornecedores fictícios.
// user_id = 1: o primeiro usuário criado por `yiic seedtestusers` (teste_superuser); as chaves estrangeiras ficam desligadas
// durante a carga das fixtures.
out.push(
  insert('inventory_item', { id: ids.inventoryItemId, name: 'Arroz branco', unit: 'Kg', minimum_stock: 10 }),
  insert('inventory_supplier', { id: ids.supplierId, name: 'Fornecedor Teste A', document: '00000000000191' }),
  insert('inventory_supplier', { id: ids.supplierId + 1, name: 'Fornecedor Teste B', document: '00000000000272' }),
  insert('inventory_quotation', { id: ids.quotationId, title: 'Cotação Teste E2E', date: '2026-02-02', status: 0, user_id: 1 }),
  insert('inventory_quotation_item', { quotation_id: ids.quotationId, item_id: ids.inventoryItemId, supplier_id: ids.supplierId, quoted_value: 5.5 }),
  insert('inventory_quotation_item', { quotation_id: ids.quotationId, item_id: ids.inventoryItemId, supplier_id: ids.supplierId + 1, quoted_value: 6.2 }),
);

out.push('SET FOREIGN_KEY_CHECKS = 1;', '');
writeFileSync(join(here, 'fixtures.sql'), out.join('\n'));
console.log(`fixtures.sql: ${out.length} linhas`);
