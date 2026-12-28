<?php

namespace Tests\Support\Seed;

/**
 * REQ-SEED `RN-SEED-25`, `-26`, `-39`: catálogo académico propio (etapas, cursos, materias, horario, períodos y escalas)
 * portado de `seed/catalogos.py`. El contenido traducible va en los cuatro idiomas activos del centro (`ADR-062`).
 */
final class AcademicCatalog
{
    /**
     * Cursos de cada etapa con su código, nombre y máximo ficticio de alumnos por grupo. En 0-3 los grupos son pequeños:
     * la regla de ratio que siembra `inf` tiene que admitirlos.
     *
     * @var array<string, list<array{code: string, max: int, name: array<string, string>}>>
     */
    private const COURSES = [
        'INF03' => [
            ['code' => 'I01', 'max' => 8, 'name' => ['es-ES' => '0-1 años', 'en' => 'Ages 0-1', 'de' => '0-1 Jahre', 'fr' => '0-1 ans']],
            ['code' => 'I12', 'max' => 12, 'name' => ['es-ES' => '1-2 años', 'en' => 'Ages 1-2', 'de' => '1-2 Jahre', 'fr' => '1-2 ans']],
            ['code' => 'I23', 'max' => 16, 'name' => ['es-ES' => '2-3 años', 'en' => 'Ages 2-3', 'de' => '2-3 Jahre', 'fr' => '2-3 ans']],
        ],
        'INF36' => [
            ['code' => 'I3', 'max' => 25, 'name' => ['es-ES' => '1.º de Infantil (3 años)', 'en' => 'Preschool year 1 (age 3)', 'de' => 'Vorschule Jahr 1 (3 Jahre)', 'fr' => 'Petite section (3 ans)']],
            ['code' => 'I4', 'max' => 25, 'name' => ['es-ES' => '2.º de Infantil (4 años)', 'en' => 'Preschool year 2 (age 4)', 'de' => 'Vorschule Jahr 2 (4 Jahre)', 'fr' => 'Moyenne section (4 ans)']],
            ['code' => 'I5', 'max' => 25, 'name' => ['es-ES' => '3.º de Infantil (5 años)', 'en' => 'Preschool year 3 (age 5)', 'de' => 'Vorschule Jahr 3 (5 Jahre)', 'fr' => 'Grande section (5 ans)']],
        ],
    ];

    /** Cursos numerados (Primaria, ESO y Bachillerato): prefijo de código, número, máximo y nombre por idioma. */
    private const NUMBERED = [
        'PRI' => ['prefix' => 'P', 'courses' => 6, 'max' => 25, 'name' => ['es-ES' => '%d.º de Primaria', 'en' => 'Primary year %d', 'de' => 'Grundschule Klasse %d', 'fr' => 'Primaire année %d']],
        'ESO' => ['prefix' => 'E', 'courses' => 4, 'max' => 30, 'name' => ['es-ES' => '%d.º de ESO', 'en' => 'Secondary year %d', 'de' => 'Sekundarstufe Klasse %d', 'fr' => 'Secondaire année %d']],
        'BAC' => ['prefix' => 'B', 'courses' => 2, 'max' => 35, 'name' => ['es-ES' => '%d.º de Bachillerato', 'en' => 'Baccalaureate year %d', 'de' => 'Abiturstufe Jahr %d', 'fr' => 'Baccalauréat année %d']],
    ];

    public const LEVELS = [
        'INF03' => ['stage' => 'infantil', 'name' => ['es-ES' => 'Educación Infantil, primer ciclo', 'en' => 'Early childhood education, first cycle', 'de' => 'Frühkindliche Bildung, erster Zyklus', 'fr' => 'Éducation préscolaire, premier cycle']],
        'INF36' => ['stage' => 'infantil', 'name' => ['es-ES' => 'Educación Infantil, segundo ciclo', 'en' => 'Early childhood education, second cycle', 'de' => 'Frühkindliche Bildung, zweiter Zyklus', 'fr' => 'Éducation préscolaire, second cycle']],
        'PRI' => ['stage' => 'primaria', 'name' => ['es-ES' => 'Educación Primaria', 'en' => 'Primary education', 'de' => 'Primarbildung', 'fr' => 'Enseignement primaire']],
        'ESO' => ['stage' => 'eso', 'name' => ['es-ES' => 'Educación Secundaria Obligatoria', 'en' => 'Compulsory secondary education', 'de' => 'Obligatorische Sekundarbildung', 'fr' => 'Enseignement secondaire obligatoire']],
        'BAC' => ['stage' => 'bachillerato', 'name' => ['es-ES' => 'Bachillerato', 'en' => 'Baccalaureate', 'de' => 'Abiturstufe', 'fr' => 'Baccalauréat']],
    ];

    private const SUBJECT_NAMES = [
        'CRE' => ['es-ES' => 'Crecimiento en armonía', 'en' => 'Growing in harmony', 'de' => 'Harmonisches Heranwachsen', 'fr' => 'Grandir en harmonie'],
        'DES' => ['es-ES' => 'Descubrimiento del entorno', 'en' => 'Discovering the environment', 'de' => 'Entdeckung der Umwelt', 'fr' => 'Découverte de l’environnement'],
        'COM' => ['es-ES' => 'Comunicación y representación', 'en' => 'Communication and expression', 'de' => 'Kommunikation und Ausdruck', 'fr' => 'Communication et expression'],
        'LEN' => ['es-ES' => 'Lengua Castellana y Literatura', 'en' => 'Spanish language and literature', 'de' => 'Spanische Sprache und Literatur', 'fr' => 'Langue et littérature espagnoles'],
        'MAT' => ['es-ES' => 'Matemáticas', 'en' => 'Mathematics', 'de' => 'Mathematik', 'fr' => 'Mathématiques'],
        'ING' => ['es-ES' => 'Inglés', 'en' => 'English', 'de' => 'Englisch', 'fr' => 'Anglais'],
        'CON' => ['es-ES' => 'Conocimiento del Medio', 'en' => 'Environmental studies', 'de' => 'Sachunterricht', 'fr' => 'Découverte du monde'],
        'ART' => ['es-ES' => 'Educación Artística', 'en' => 'Arts education', 'de' => 'Kunsterziehung', 'fr' => 'Éducation artistique'],
        'EFI' => ['es-ES' => 'Educación Física', 'en' => 'Physical education', 'de' => 'Sport', 'fr' => 'Éducation physique'],
        'REL' => ['es-ES' => 'Religión o Atención Educativa', 'en' => 'Religion or educational support', 'de' => 'Religion oder Ersatzunterricht', 'fr' => 'Religion ou accompagnement éducatif'],
        'GEH' => ['es-ES' => 'Geografía e Historia', 'en' => 'Geography and history', 'de' => 'Geografie und Geschichte', 'fr' => 'Histoire et géographie'],
        'BYG' => ['es-ES' => 'Biología y Geología', 'en' => 'Biology and geology', 'de' => 'Biologie und Geologie', 'fr' => 'Biologie et géologie'],
        'FYQ' => ['es-ES' => 'Física y Química', 'en' => 'Physics and chemistry', 'de' => 'Physik und Chemie', 'fr' => 'Physique et chimie'],
        'TEC' => ['es-ES' => 'Tecnología y Digitalización', 'en' => 'Technology and digital skills', 'de' => 'Technik und Digitalisierung', 'fr' => 'Technologie et numérique'],
        'MUS' => ['es-ES' => 'Música', 'en' => 'Music', 'de' => 'Musik', 'fr' => 'Musique'],
        'FIL' => ['es-ES' => 'Filosofía', 'en' => 'Philosophy', 'de' => 'Philosophie', 'fr' => 'Philosophie'],
        'HIS' => ['es-ES' => 'Historia de España', 'en' => 'History of Spain', 'de' => 'Geschichte Spaniens', 'fr' => 'Histoire de l’Espagne'],
        'FIS' => ['es-ES' => 'Física', 'en' => 'Physics', 'de' => 'Physik', 'fr' => 'Physique'],
        'QUI' => ['es-ES' => 'Química', 'en' => 'Chemistry', 'de' => 'Chemie', 'fr' => 'Chimie'],
    ];

    /** Materias que cursa cada grupo, por etapa. */
    private const LEVEL_SUBJECTS = [
        'INF03' => ['CRE', 'DES', 'COM'],
        'INF36' => ['CRE', 'DES', 'COM', 'ING', 'REL'],
        'PRI' => ['LEN', 'MAT', 'CON', 'ING', 'ART', 'EFI', 'REL'],
        'ESO' => ['LEN', 'MAT', 'ING', 'GEH', 'BYG', 'FYQ', 'EFI', 'TEC', 'MUS', 'REL'],
        'BAC' => ['LEN', 'MAT', 'ING', 'FIL', 'HIS', 'FIS', 'QUI', 'EFI'],
    ];

    /** Espacios comunes (no admiten sesiones; las aulas de grupo las genera el bloque). */
    public const RESOURCES = [['BIB', 'Biblioteca'], ['GIM', 'Gimnasio'], ['INFO', 'Aula de informática']];

    /** Períodos lectivos: mes y día de inicio y fin, relativos al curso de referencia (`0` o `1` año después). */
    public const PERIODS = [
        ['name' => ['es-ES' => 'Primer trimestre', 'en' => 'First term', 'de' => 'Erstes Trimester', 'fr' => 'Premier trimestre'], 'from' => [0, '09-08'], 'to' => [0, '12-22']],
        ['name' => ['es-ES' => 'Segundo trimestre', 'en' => 'Second term', 'de' => 'Zweites Trimester', 'fr' => 'Deuxième trimestre'], 'from' => [1, '01-08'], 'to' => [1, '03-27']],
        ['name' => ['es-ES' => 'Tercer trimestre', 'en' => 'Third term', 'de' => 'Drittes Trimester', 'fr' => 'Troisième trimestre'], 'from' => [1, '04-07'], 'to' => [1, '06-22']],
    ];

    /** Períodos de evaluación parciales (`calif`), uno por período lectivo y en su orden. */
    public const EVALUATION_PERIODS = [
        ['es-ES' => 'Primera evaluación', 'en' => 'First assessment', 'de' => 'Erste Bewertung', 'fr' => 'Première évaluation'],
        ['es-ES' => 'Segunda evaluación', 'en' => 'Second assessment', 'de' => 'Zweite Bewertung', 'fr' => 'Deuxième évaluation'],
        ['es-ES' => 'Tercera evaluación', 'en' => 'Third assessment', 'de' => 'Dritte Bewertung', 'fr' => 'Troisième évaluation'],
    ];

    /**
     * `RN-SEED-46`, `OPEN-SEED-21`: el primer trimestre del curso ha terminado si hoy es posterior a su último día.
     */
    public static function firstTermEndsOn(int $start): string
    {
        [$offset, $day] = self::PERIODS[0]['to'];

        return ($start + $offset).'-'.$day;
    }

    /** Franjas del horario ordinario, iguales en todas las etapas y de lunes a viernes. */
    public const SLOTS = [['09:00', '09:50'], ['09:50', '10:40'], ['10:40', '11:30'], ['12:00', '12:50'], ['12:50', '13:40'], ['13:40', '14:30']];

    public const WEEKDAYS = 5;

    /** Tramo de cada curso de primer ciclo (`inf`, `ADR-020`). */
    /** Bloque `agenda_infantil`: textos ficticios del parte, sin información sanitaria (`RN-INF-23`). */
    public const DAILY_MOODS = ['contento', 'tranquilo', 'inquieto', 'triste'];

    public const DAILY_NOTES = ['Texto FICTICIO: mañana de juego libre en el aula.', 'Texto FICTICIO: paseo por el patio y cuento.'];

    public const DAILY_MILESTONES = ['Hito FICTICIO: apila tres bloques.', 'Hito FICTICIO: nombra un animal del cuento.'];

    public const ADAPTATION_NOTES = ['Plan FICTICIO: incorporación progresiva durante la primera semana.', 'Plan FICTICIO: estancia que se alarga cada día.'];

    public const ADAPTATION_EVOLUTIONS = ['Evolución FICTICIA: juega con los bloques junto a la educadora.', 'Evolución FICTICIA: se despide con calma y explora el aula.', 'Evolución FICTICIA: participa en el corro de canciones.'];

    /** Hora de salida prevista de cada uno de los días del plan (entrada a las 09:00). */
    public const ADAPTATION_EXITS = ['10:00', '10:30', '11:00', '12:00', '13:00'];

    /** Bloque `informes_infantil`: indicadores, observaciones y comentario ficticios, sin información sanitaria (`RN-INF-23`). */
    public const DEVELOPMENT_INDICATORS = [
        'armonia' => ['Indicador FICTICIO: elige un juego y lo disfruta.', 'Indicador FICTICIO: recoge los bloques al terminar.'],
        'entorno' => ['Indicador FICTICIO: explora los rincones del aula.', 'Indicador FICTICIO: reconoce los colores del patio.'],
        'comunicacion' => ['Indicador FICTICIO: nombra a los animales del cuento.', 'Indicador FICTICIO: sigue el ritmo de las canciones.'],
    ];

    public const DEVELOPMENT_NOTES = ['Observación FICTICIA: participa con interés en las propuestas del aula.', 'Observación FICTICIA: disfruta de los cuentos y las construcciones.'];

    public const DEVELOPMENT_COMMENT = 'Comentario FICTICIO del trimestre: avanza a su ritmo y comparte los materiales.';

    public const INFANT_BANDS = ['I01' => '0-1', 'I12' => '1-2', 'I23' => '2-3'];

    /** `RN-SEED-48`: la referencia de las reglas de ratio de la demo dice visiblemente que es ficticia. */
    public const RATIO_REFERENCE = 'Regla FICTICIA de demostración (datos sintéticos): no procede de ninguna norma real.';

    /** Autorización administrativa del 0-3, ficticia y rotulada como tal (`RN-SEED-48`). */
    public const CYCLE_AUTHORIZATION = [
        'reference' => 'DEMO-AUT-0-3', 'issuing_body' => 'Administración ficticia de demostración', 'valid_until' => null,
        'notes' => 'Autorización ficticia de un centro de demostración; no acredita nada.',
    ];

    public const RATIO_EXCEPTION_REASON = 'Excepción ficticia de demostración: escolarización a mitad de curso.';

    public const RATIO_EXCEPTION_CANCELLATION = 'Anulación ficticia de demostración: la plaza no llegó a ocuparse.';

    /** Edad ordinaria del alumnado de un curso: la que cumple en el año natural en que empieza el curso académico. */
    public static function age(string $course): int
    {
        return match (true) {
            // `I01`, `I12`, `I23`: la primera cifra es la edad; en `I3`-`I5`, la única.
            $course[0] === 'I' => (int) $course[1],
            default => ['P' => 5, 'E' => 11, 'B' => 15][$course[0]] + (int) $course[1],
        };
    }

    /**
     * Etapas del perfil, en orden, con su régimen (`RN-SEED-26`, `ADR-020`).
     *
     * @return array<string, string> código de etapa => régimen
     */
    public static function levels(DemoProfile $profile): array
    {
        return match ($profile) {
            DemoProfile::Concertado => ['INF03' => 'privado', 'INF36' => 'concertado', 'PRI' => 'concertado', 'ESO' => 'concertado'],
            DemoProfile::Publico => ['INF36' => 'publico', 'PRI' => 'publico'],
            DemoProfile::Privado => ['INF36' => 'privado', 'PRI' => 'privado', 'ESO' => 'privado', 'BAC' => 'privado'],
        };
    }

    /**
     * @return list<array{code: string, max: int, name: array<string, string>}>
     */
    public static function courses(string $level): array
    {
        if (isset(self::COURSES[$level])) {
            return self::COURSES[$level];
        }

        $numbered = self::NUMBERED[$level];

        return array_map(fn (int $n): array => [
            'code' => $numbered['prefix'].$n,
            'max' => $numbered['max'],
            'name' => array_map(fn (string $pattern): string => sprintf($pattern, $n), $numbered['name']),
        ], range(1, $numbered['courses']));
    }

    /**
     * @return array<string, array<string, string>> código => nombre traducible
     */
    public static function subjects(string $level): array
    {
        $codes = self::LEVEL_SUBJECTS[$level];

        return array_combine($codes, array_map(fn (string $code): array => self::SUBJECT_NAMES[$code], $codes));
    }
}
