<?php

class AcadRepository
{
    /** Estados académicos (tabla estado, reltipo ACAD_MATRICULA / ACAD_INTENTO). */
    public const ESTADO_MATRICULADO = 11;
    public const ESTADO_RETIRADO = 12;
    public const ESTADO_GRADUADO = 13;
    public const ESTADO_PENDIENTE = 14;
    public const ESTADO_CALIFICADO = 15;
    public const ESTADO_AUTO_CALIFICADO = 16;

    private PDO $pdo;

    public function __construct(?PDO $pdo = null)
    {
        if ($pdo === null) {
            $pdo = (new Database())->connect();
        }
        $this->pdo = $pdo;
    }

    /* ------------------------------------------------------------------ */
    /* Currículo                                                          */
    /* ------------------------------------------------------------------ */

    /** @return list<array<string, mixed>> */
    public function getLevels(int $empresaId): array
    {
        $nd = SoftDeleteService::sqlAndNotDeleted($this->pdo, 'acad_level');
        $stmt = $this->pdo->prepare("
            SELECT * FROM acad_level
            WHERE empresa_id = ? AND estado_id = 1 {$nd}
            ORDER BY orden, codigo
        ");
        $stmt->execute([$empresaId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findLevel(int $empresaId, int $levelId): ?array
    {
        $nd = SoftDeleteService::sqlAndNotDeleted($this->pdo, 'acad_level');
        $stmt = $this->pdo->prepare("
            SELECT * FROM acad_level WHERE empresa_id = ? AND id = ? {$nd} LIMIT 1
        ");
        $stmt->execute([$empresaId, $levelId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** @return list<array<string, mixed>> */
    public function getModulesByLevel(int $empresaId, int $levelId): array
    {
        $nd = SoftDeleteService::sqlAndNotDeleted($this->pdo, 'acad_module');
        $stmt = $this->pdo->prepare("
            SELECT * FROM acad_module
            WHERE empresa_id = ? AND level_id = ? AND estado_id = 1 {$nd}
            ORDER BY orden, id
        ");
        $stmt->execute([$empresaId, $levelId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findModule(int $empresaId, int $moduleId): ?array
    {
        $nd = SoftDeleteService::sqlAndNotDeleted($this->pdo, 'acad_module');
        $stmt = $this->pdo->prepare("
            SELECT * FROM acad_module WHERE empresa_id = ? AND id = ? {$nd} LIMIT 1
        ");
        $stmt->execute([$empresaId, $moduleId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** @return list<array<string, mixed>> */
    public function getUnitsByModule(int $empresaId, int $moduleId): array
    {
        $nd = SoftDeleteService::sqlAndNotDeleted($this->pdo, 'acad_unit');
        $stmt = $this->pdo->prepare("
            SELECT * FROM acad_unit
            WHERE empresa_id = ? AND module_id = ? AND estado_id = 1 {$nd}
            ORDER BY orden, id
        ");
        $stmt->execute([$empresaId, $moduleId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findUnit(int $empresaId, int $unitId): ?array
    {
        $nd = SoftDeleteService::sqlAndNotDeleted($this->pdo, 'acad_unit');
        $stmt = $this->pdo->prepare("
            SELECT * FROM acad_unit WHERE empresa_id = ? AND id = ? {$nd} LIMIT 1
        ");
        $stmt->execute([$empresaId, $unitId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** @return list<array<string, mixed>> */
    public function getLessonsByUnit(int $empresaId, int $unitId): array
    {
        $nd = SoftDeleteService::sqlAndNotDeleted($this->pdo, 'acad_lesson');
        $stmt = $this->pdo->prepare("
            SELECT * FROM acad_lesson
            WHERE empresa_id = ? AND unit_id = ? AND estado_id = 1 {$nd}
            ORDER BY orden, id
        ");
        $stmt->execute([$empresaId, $unitId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findLesson(int $empresaId, int $lessonId): ?array
    {
        $nd = SoftDeleteService::sqlAndNotDeleted($this->pdo, 'acad_lesson');
        $stmt = $this->pdo->prepare("
            SELECT * FROM acad_lesson WHERE empresa_id = ? AND id = ? {$nd} LIMIT 1
        ");
        $stmt->execute([$empresaId, $lessonId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** @return list<array<string, mixed>> */
    public function getExercisesByLesson(int $empresaId, int $lessonId): array
    {
        $nd = SoftDeleteService::sqlAndNotDeleted($this->pdo, 'acad_exercise', 'e');
        $stmt = $this->pdo->prepare("
            SELECT e.*, s.codigo AS skill_codigo, t.codigo AS exercise_type_codigo
            FROM acad_exercise e
            INNER JOIN acad_skill s ON s.id = e.skill_id
            INNER JOIN acad_exercise_type t ON t.id = e.exercise_type_id
            WHERE e.empresa_id = ? AND e.lesson_id = ? AND e.estado_id = 1 {$nd}
            ORDER BY e.orden, e.id
        ");
        $stmt->execute([$empresaId, $lessonId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findExercise(int $empresaId, int $exerciseId): ?array
    {
        $stmt = $this->pdo->prepare("
            SELECT e.*, s.codigo AS skill_codigo, t.codigo AS exercise_type_codigo,
                   l.titulo_en AS lesson_titulo_en, l.unit_id AS unit_id,
                   u.titulo_en AS unit_titulo_en, u.module_id AS module_id,
                   mo.level_id AS level_id
            FROM acad_exercise e
            INNER JOIN acad_skill s ON s.id = e.skill_id
            INNER JOIN acad_exercise_type t ON t.id = e.exercise_type_id
            INNER JOIN acad_lesson l ON l.id = e.lesson_id
            INNER JOIN acad_unit u ON u.id = l.unit_id
            INNER JOIN acad_module mo ON mo.id = u.module_id
            WHERE e.empresa_id = ? AND e.id = ?
            LIMIT 1
        ");
        $stmt->execute([$empresaId, $exerciseId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /* ------------------------------------------------------------------ */
    /* Opciones de opción múltiple                                        */
    /* ------------------------------------------------------------------ */

    /** @return list<array<string, mixed>> */
    public function getOptionsByExercise(int $exerciseId): array
    {
        $stmt = $this->pdo->prepare('
            SELECT * FROM acad_exercise_option
            WHERE exercise_id = ? AND deleted_at IS NULL
            ORDER BY orden, id
        ');
        $stmt->execute([$exerciseId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findOption(int $optionId): ?array
    {
        $stmt = $this->pdo->prepare('SELECT * FROM acad_exercise_option WHERE id = ? AND deleted_at IS NULL LIMIT 1');
        $stmt->execute([$optionId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function deleteOptionsByExercise(int $exerciseId): void
    {
        $stmt = $this->pdo->prepare('DELETE FROM acad_exercise_option WHERE exercise_id = ?');
        $stmt->execute([$exerciseId]);
    }

    public function insertOption(int $exerciseId, string $textoEn, bool $esCorrecta, int $orden, ?int $blankIndex = null): int
    {
        $stmt = $this->pdo->prepare('
            INSERT INTO acad_exercise_option (exercise_id, texto_en, es_correcta, blank_index, orden, created_at)
            VALUES (?, ?, ?, ?, ?, NOW(3))
        ');
        $stmt->execute([$exerciseId, $textoEn, $esCorrecta ? 1 : 0, $blankIndex, $orden]);

        return (int)$this->pdo->lastInsertId();
    }

    /* ------------------------------------------------------------------ */
    /* Audios de referencia (N por ejercicio)                             */
    /* ------------------------------------------------------------------ */

    /** @return list<array<string, mixed>> */
    public function getReferenceAudiosByExercise(int $exerciseId): array
    {
        $stmt = $this->pdo->prepare('
            SELECT * FROM acad_exercise_reference_audio
            WHERE exercise_id = ? AND deleted_at IS NULL
            ORDER BY orden, id
        ');
        $stmt->execute([$exerciseId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function findReferenceAudio(int $exerciseId, int $referenceAudioId): ?array
    {
        $stmt = $this->pdo->prepare('
            SELECT * FROM acad_exercise_reference_audio
            WHERE id = ? AND exercise_id = ? AND deleted_at IS NULL LIMIT 1
        ');
        $stmt->execute([$referenceAudioId, $exerciseId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Un audio de referencia por id, sin importar a qué ejercicio pertenece
     * hoy, filtrado por la empresa de su ejercicio dueño (null si es de otra
     * empresa) — para reutilizarlo en otro ejercicio sin poder cruzar tenants
     * (ver AcadExerciseService::linkReferenceAudio).
     */
    public function findReferenceAudioWithEmpresa(int $empresaId, int $referenceAudioId): ?array
    {
        $stmt = $this->pdo->prepare('
            SELECT ra.*
            FROM acad_exercise_reference_audio ra
            INNER JOIN acad_exercise e ON e.id = ra.exercise_id
            WHERE ra.id = ? AND ra.deleted_at IS NULL AND e.empresa_id = ?
            LIMIT 1
        ');
        $stmt->execute([$referenceAudioId, $empresaId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Catálogo de TODOS los audios de referencia vivos del módulo (no solo
     * los de un ejercicio), con su unit/lesson/exercise de contexto, para
     * poder buscar uno ya cargado y reutilizarlo en otro ejercicio en vez de
     * regrabarlo o restaurarlo a ciegas (ver AcadExerciseService::audioLibrary).
     *
     * @return list<array<string, mixed>>
     */
    public function listReferenceAudioCatalog(int $empresaId, ?int $unitId, ?int $lessonId, ?string $search): array
    {
        $sql = '
            SELECT ra.id, ra.exercise_id, ra.texto_en, ra.ruta, ra.tamano_bytes, ra.orden, ra.created_at,
                   e.titulo_en AS exercise_titulo_en, e.lesson_id,
                   l.titulo_en AS lesson_titulo_en, l.unit_id,
                   u.titulo_en AS unit_titulo_en
            FROM acad_exercise_reference_audio ra
            INNER JOIN acad_exercise e ON e.id = ra.exercise_id
            INNER JOIN acad_lesson l ON l.id = e.lesson_id
            INNER JOIN acad_unit u ON u.id = l.unit_id
            WHERE ra.deleted_at IS NULL AND e.empresa_id = ?
        ';
        $params = [$empresaId];

        if ($unitId !== null) {
            $sql .= ' AND u.id = ?';
            $params[] = $unitId;
        }
        if ($lessonId !== null) {
            $sql .= ' AND l.id = ?';
            $params[] = $lessonId;
        }
        if ($search !== null) {
            $sql .= ' AND (e.titulo_en LIKE ? OR l.titulo_en LIKE ? OR u.titulo_en LIKE ? OR ra.texto_en LIKE ?)';
            $like = '%' . $search . '%';
            array_push($params, $like, $like, $like, $like);
        }

        $sql .= ' ORDER BY u.orden, l.orden, e.orden, ra.orden';

        $stmt = $this->pdo->prepare($sql);
        $stmt->execute($params);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    public function insertReferenceAudio(int $exerciseId, ?string $textoEn, string $ruta, int $orden, int $tamanoBytes): int
    {
        $stmt = $this->pdo->prepare('
            INSERT INTO acad_exercise_reference_audio (exercise_id, texto_en, ruta, tamano_bytes, orden, created_at)
            VALUES (?, ?, ?, ?, ?, NOW(3))
        ');
        $stmt->execute([$exerciseId, $textoEn, $ruta, $tamanoBytes, $orden]);

        return (int)$this->pdo->lastInsertId();
    }

    /**
     * Total de bytes usados por audios de Acad (referencia + grabaciones de
     * estudiantes), solo filas vivas — ver AcadMediaQuotaService.
     */
    public function sumAcadMediaBytes(): int
    {
        $ref = (int)$this->pdo->query(
            'SELECT COALESCE(SUM(tamano_bytes), 0) FROM acad_exercise_reference_audio WHERE deleted_at IS NULL'
        )->fetchColumn();

        $attempt = (int)$this->pdo->query(
            'SELECT COALESCE(SUM(tamano_bytes), 0) FROM acad_attempt WHERE deleted_at IS NULL'
        )->fetchColumn();

        return $ref + $attempt;
    }

    public function deleteReferenceAudio(int $referenceAudioId): void
    {
        $stmt = $this->pdo->prepare('UPDATE acad_exercise_reference_audio SET deleted_at = NOW(3) WHERE id = ?');
        $stmt->execute([$referenceAudioId]);
    }

    /* ------------------------------------------------------------------ */
    /* Matrícula (nivel actual del estudiante)                             */
    /* ------------------------------------------------------------------ */

    public function findEnrolment(int $empresaId, int $usuarioId): ?array
    {
        $stmt = $this->pdo->prepare('
            SELECT en.*, lv.codigo AS level_codigo, lv.nombre_en AS level_nombre_en
            FROM acad_enrolment en
            INNER JOIN acad_level lv ON lv.id = en.level_id
            WHERE en.empresa_id = ? AND en.usuario_id = ? AND en.deleted_at IS NULL
            LIMIT 1
        ');
        $stmt->execute([$empresaId, $usuarioId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function upsertEnrolment(int $empresaId, int $usuarioId, int $levelId, ?int $sedeId = null): void
    {
        $stmt = $this->pdo->prepare('
            INSERT INTO acad_enrolment (empresa_id, sede_id, usuario_id, level_id, estado_id, created_at)
            VALUES (?, ?, ?, ?, ?, NOW(3))
            ON DUPLICATE KEY UPDATE level_id = VALUES(level_id), sede_id = VALUES(sede_id), estado_id = VALUES(estado_id)
        ');
        $stmt->execute([$empresaId, $sedeId, $usuarioId, $levelId, self::ESTADO_MATRICULADO]);
    }

    /* ------------------------------------------------------------------ */
    /* Intentos                                                           */
    /* ------------------------------------------------------------------ */

    public function findLatestAttempt(int $empresaId, int $exerciseId, int $usuarioId): ?array
    {
        $stmt = $this->pdo->prepare('
            SELECT * FROM acad_attempt
            WHERE empresa_id = ? AND exercise_id = ? AND usuario_id = ? AND deleted_at IS NULL
            ORDER BY id DESC LIMIT 1
        ');
        $stmt->execute([$empresaId, $exerciseId, $usuarioId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    public function findAttempt(int $empresaId, int $attemptId): ?array
    {
        $stmt = $this->pdo->prepare('
            SELECT * FROM acad_attempt WHERE empresa_id = ? AND id = ? AND deleted_at IS NULL LIMIT 1
        ');
        $stmt->execute([$empresaId, $attemptId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Datos mínimos para decidir quién puede escuchar la grabación de un
     * intento (sin filtrar por empresa: el service compara contra la sesión).
     *
     * @return array{id: int|string, empresa_id: int|string, usuario_id: int|string, audio_ruta: string}|null
     */
    public function findAttemptAudio(int $attemptId): ?array
    {
        $stmt = $this->pdo->prepare('
            SELECT id, empresa_id, usuario_id, audio_ruta
            FROM acad_attempt
            WHERE id = ? AND audio_ruta IS NOT NULL AND deleted_at IS NULL
            LIMIT 1
        ');
        $stmt->execute([$attemptId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * @param array<string, mixed> $data
     */
    public function insertAttempt(array $data): int
    {
        $stmt = $this->pdo->prepare('
            INSERT INTO acad_attempt (
                empresa_id, exercise_id, reference_audio_id, usuario_id, iniciado_at, enviado_at,
                respuesta_texto, selected_option_id, audio_ruta, tamano_bytes, meta_json,
                score, feedback_en, calificado_by, calificado_at, estado_id, created_at
            ) VALUES (
                ?, ?, ?, ?, ?, ?,
                ?, ?, ?, ?, ?,
                ?, ?, ?, ?, ?, NOW(3)
            )
        ');
        $stmt->execute([
            $data['empresa_id'],
            $data['exercise_id'],
            $data['reference_audio_id'] ?? null,
            $data['usuario_id'],
            $data['iniciado_at'] ?? null,
            $data['enviado_at'] ?? null,
            $data['respuesta_texto'] ?? null,
            $data['selected_option_id'] ?? null,
            $data['audio_ruta'] ?? null,
            $data['tamano_bytes'] ?? null,
            $data['meta_json'] ?? null,
            $data['score'] ?? null,
            $data['feedback_en'] ?? null,
            $data['calificado_by'] ?? null,
            $data['calificado_at'] ?? null,
            $data['estado_id'],
        ]);

        return (int)$this->pdo->lastInsertId();
    }

    /**
     * Intento activo (cualquier estado, PENDIENTE/CALIFICADO/AUTO_CALIFICADO) ya
     * registrado para un audio de referencia puntual de un estudiante — usado
     * para bloquear en el servidor una segunda grabación sobre el mismo slot ya
     * confirmado (no solo deshabilitar el botón en el navegador).
     */
    public function findAttemptForReferenceAudio(int $empresaId, int $exerciseId, int $referenceAudioId, int $usuarioId): ?array
    {
        $stmt = $this->pdo->prepare('
            SELECT * FROM acad_attempt
            WHERE empresa_id = ? AND exercise_id = ? AND reference_audio_id = ? AND usuario_id = ? AND deleted_at IS NULL
            ORDER BY id DESC LIMIT 1
        ');
        $stmt->execute([$empresaId, $exerciseId, $referenceAudioId, $usuarioId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /** Intento de audio activo sin audio de referencia asociado (ejercicio de un solo audio). */
    public function findAttemptWithoutReferenceAudio(int $empresaId, int $exerciseId, int $usuarioId): ?array
    {
        $stmt = $this->pdo->prepare('
            SELECT * FROM acad_attempt
            WHERE empresa_id = ? AND exercise_id = ? AND usuario_id = ? AND reference_audio_id IS NULL AND deleted_at IS NULL
            ORDER BY id DESC LIMIT 1
        ');
        $stmt->execute([$empresaId, $exerciseId, $usuarioId]);

        return $stmt->fetch(PDO::FETCH_ASSOC) ?: null;
    }

    /**
     * Historial COMPLETO (no solo el último) de tomas confirmadas de un
     * estudiante para un audio de referencia — usado por TONGUE_TWISTER, que
     * a diferencia de AUDIO_RESPONSE no bloquea tras la primera confirmación:
     * cada toma queda registrada para poder mostrar la progresión de
     * duración entre intentos.
     *
     * @return list<array<string, mixed>>
     */
    public function findAttemptsHistoryForReferenceAudio(int $empresaId, int $exerciseId, int $referenceAudioId, int $usuarioId): array
    {
        $stmt = $this->pdo->prepare('
            SELECT * FROM acad_attempt
            WHERE empresa_id = ? AND exercise_id = ? AND reference_audio_id = ? AND usuario_id = ? AND deleted_at IS NULL
            ORDER BY id ASC
        ');
        $stmt->execute([$empresaId, $exerciseId, $referenceAudioId, $usuarioId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC) ?: [];
    }

    public function gradeAttempt(int $attemptId, float $score, ?string $feedbackEn, int $calificadoBy): void
    {
        $stmt = $this->pdo->prepare('
            UPDATE acad_attempt
            SET score = ?, feedback_en = ?, calificado_by = ?, calificado_at = NOW(3), estado_id = ?
            WHERE id = ?
        ');
        $stmt->execute([$score, $feedbackEn, $calificadoBy, self::ESTADO_CALIFICADO, $attemptId]);
    }

    /** ¿El intento pertenece a un estudiante visible para esas sedes? (null = sin restricción). */
    public function isAttemptVisibleToSedes(int $attemptId, ?array $sedeIds): bool
    {
        [$sedeSql, $sedeParams] = $this->attemptSedeFilter($sedeIds);
        $stmt = $this->pdo->prepare('SELECT 1 FROM acad_attempt a WHERE a.id = ? AND a.deleted_at IS NULL' . $sedeSql . ' LIMIT 1');
        $stmt->execute([$attemptId, ...$sedeParams]);

        return $stmt->fetchColumn() !== false;
    }

    /** @return list<array<string, mixed>> */
    public function findPendingAttempts(int $empresaId, ?array $sedeIds = null): array
    {
        [$sedeSql, $sedeParams] = $this->attemptSedeFilter($sedeIds);
        $stmt = $this->pdo->prepare('
            SELECT a.*, e.titulo_en AS exercise_titulo_en, e.skill_id, s.codigo AS skill_codigo,
                   e.max_score, u.username AS estudiante_username,
                   ra.texto_en AS reference_audio_texto_en, ra.orden AS reference_audio_orden
            FROM acad_attempt a
            INNER JOIN acad_exercise e ON e.id = a.exercise_id
            INNER JOIN acad_skill s ON s.id = e.skill_id
            INNER JOIN usuario u ON u.id = a.usuario_id
            LEFT JOIN acad_exercise_reference_audio ra ON ra.id = a.reference_audio_id
            WHERE a.empresa_id = ? AND a.estado_id = ? AND a.deleted_at IS NULL'
            . $sedeSql . '
            ORDER BY a.enviado_at ASC, a.id ASC
        ');
        $stmt->execute([$empresaId, self::ESTADO_PENDIENTE, ...$sedeParams]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return list<array<string, mixed>> */
    public function findAttemptsByUser(int $empresaId, int $usuarioId): array
    {
        $stmt = $this->pdo->prepare('
            SELECT a.*, e.titulo_en AS exercise_titulo_en, e.skill_id, s.codigo AS skill_codigo, e.max_score
            FROM acad_attempt a
            INNER JOIN acad_exercise e ON e.id = a.exercise_id
            INNER JOIN acad_skill s ON s.id = e.skill_id
            WHERE a.empresa_id = ? AND a.usuario_id = ? AND a.deleted_at IS NULL
            ORDER BY a.id DESC
        ');
        $stmt->execute([$empresaId, $usuarioId]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /* ------------------------------------------------------------------ */
    /* Progreso agregado                                                   */
    /* ------------------------------------------------------------------ */

    /**
     * Filtro por sede para consultas sobre acad_attempt (alias "a"): el
     * estudiante es visible si ninguna de sus matrículas tiene sede, o si
     * alguna está en $sedeIds. null = sin filtro.
     *
     * @param list<int>|null $sedeIds
     * @return array{0: string, 1: list<int>} SQL (empieza con AND) y parámetros
     */
    private function attemptSedeFilter(?array $sedeIds): array
    {
        if ($sedeIds === null) {
            return ['', []];
        }

        $base = 'FROM acad_enrolment se WHERE se.empresa_id = a.empresa_id AND se.usuario_id = a.usuario_id AND se.deleted_at IS NULL';
        $sql = " AND (NOT EXISTS (SELECT 1 {$base} AND se.sede_id IS NOT NULL)";
        $params = [];
        if ($sedeIds !== []) {
            $sql .= " OR EXISTS (SELECT 1 {$base} AND se.sede_id IN (" . implode(',', array_fill(0, count($sedeIds), '?')) . '))';
            $params = array_map('intval', $sedeIds);
        }

        return [$sql . ')', $params];
    }

    /**
     * Solo cuenta el ÚLTIMO intento de cada (estudiante, ejercicio, audio de
     * referencia): repetir un ejercicio sustituye la nota anterior en
     * promedios y conteos, no se suma a ella. Requiere el alias "a".
     */
    private const SOLO_ULTIMO_INTENTO = ' AND NOT EXISTS (
        SELECT 1 FROM acad_attempt n
        WHERE n.empresa_id = a.empresa_id AND n.usuario_id = a.usuario_id
          AND n.exercise_id = a.exercise_id AND n.reference_audio_id <=> a.reference_audio_id
          AND n.deleted_at IS NULL AND n.id > a.id
    )';

    /** @return list<array<string, mixed>> */
    public function progressByStudent(int $empresaId, ?array $sedeIds = null): array
    {
        $sedeSql = '';
        $sedeParams = [];
        if ($sedeIds !== null) {
            $sedeSql = ' AND (en.sede_id IS NULL' . ($sedeIds !== [] ? ' OR en.sede_id IN (' . implode(',', array_fill(0, count($sedeIds), '?')) . ')' : '') . ')';
            $sedeParams = array_map('intval', $sedeIds);
        }
        $stmt = $this->pdo->prepare('
            SELECT
                u.id AS usuario_id, u.username,
                en.level_id, lv.codigo AS level_codigo,
                COUNT(DISTINCT a.id) AS intentos,
                SUM(CASE WHEN a.estado_id IN (?, ?) THEN 1 ELSE 0 END) AS calificados,
                SUM(CASE WHEN a.estado_id = ? THEN 1 ELSE 0 END) AS pendientes,
                AVG(CASE WHEN a.estado_id IN (?, ?) THEN a.score ELSE NULL END) AS promedio_score
            FROM acad_enrolment en
            INNER JOIN usuario u ON u.id = en.usuario_id
            INNER JOIN acad_level lv ON lv.id = en.level_id
            LEFT JOIN acad_attempt a ON a.usuario_id = en.usuario_id AND a.empresa_id = en.empresa_id AND a.deleted_at IS NULL'
            . self::SOLO_ULTIMO_INTENTO . '
            WHERE en.empresa_id = ? AND en.deleted_at IS NULL' . $sedeSql . '
            GROUP BY u.id, u.username, en.level_id, lv.codigo
            ORDER BY u.username
        ');
        $stmt->execute([
            self::ESTADO_CALIFICADO, self::ESTADO_AUTO_CALIFICADO,
            self::ESTADO_PENDIENTE,
            self::ESTADO_CALIFICADO, self::ESTADO_AUTO_CALIFICADO,
            $empresaId, ...$sedeParams,
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }

    /** @return list<array<string, mixed>> */
    public function progressByStudentSkill(int $empresaId, int $usuarioId): array
    {
        $stmt = $this->pdo->prepare('
            SELECT
                s.codigo AS skill_codigo,
                COUNT(DISTINCT a.id) AS intentos,
                SUM(CASE WHEN a.estado_id IN (?, ?) THEN 1 ELSE 0 END) AS calificados,
                AVG(CASE WHEN a.estado_id IN (?, ?) THEN a.score ELSE NULL END) AS promedio_score
            FROM acad_attempt a
            INNER JOIN acad_exercise e ON e.id = a.exercise_id
            INNER JOIN acad_skill s ON s.id = e.skill_id
            WHERE a.empresa_id = ? AND a.usuario_id = ? AND a.deleted_at IS NULL'
            . self::SOLO_ULTIMO_INTENTO . '
            GROUP BY s.codigo
            ORDER BY s.codigo
        ');
        $stmt->execute([
            self::ESTADO_CALIFICADO, self::ESTADO_AUTO_CALIFICADO,
            self::ESTADO_CALIFICADO, self::ESTADO_AUTO_CALIFICADO,
            $empresaId, $usuarioId,
        ]);

        return $stmt->fetchAll(PDO::FETCH_ASSOC);
    }
}
