<?php

class AcadController
{
    private ModuleService $moduleService;
    private AcadStudyService $studyService;
    private AcadPracticeViewService $practiceViewService;
    private AcadExerciseOptionService $optionService;
    private AcadExerciseService $exerciseService;
    private AcadAttemptService $attemptService;
    private AcadProgressService $progressService;

    public function __construct()
    {
        $this->moduleService = new ModuleService();
        $this->studyService = new AcadStudyService();
        $this->practiceViewService = new AcadPracticeViewService();
        $this->optionService = new AcadExerciseOptionService();
        $this->exerciseService = new AcadExerciseService();
        $this->attemptService = new AcadAttemptService();
        $this->progressService = new AcadProgressService();
    }

    /**
     * Sin vista propia: redirige al listado genérico de ítems hijos del hub
     * Academic, igual que SgdController::index().
     */
    public function index(): void
    {
        $item = $this->moduleService->findCurrentItem('acad');
        if ($item) {
            header('Location: ?url=dashboard/item/' . (int)$item['id']);
            exit;
        }

        $_SESSION['flash_notice'] = 'No se encontró el ítem de menú Academic.';
        header('Location: ?url=dashboard');
        exit;
    }

    public function study(): void
    {
        if (!PermisoService::can('acad/study', 'ver')) {
            $this->deny();
        }

        $empresaId = (int)($_SESSION['empresa_id'] ?? 0);
        $levelId = (int)($_GET['level_id'] ?? 0);
        $moduleId = (int)($_GET['module_id'] ?? 0);
        $unitId = (int)($_GET['unit_id'] ?? 0);
        $lessonId = (int)($_GET['lesson_id'] ?? 0);

        $data = $this->studyService->buildViewData($empresaId, $levelId, $moduleId, $unitId, $lessonId);
        $levels = $data['levels'];
        $modules = $data['modules'];
        $units = $data['units'];
        $lessons = $data['lessons'];
        $exercises = $data['exercises'];
        $currentLesson = $data['currentLesson'];
        $currentLevel = $data['currentLevel'];
        $currentModule = $data['currentModule'];
        $currentUnit = $data['currentUnit'];

        $breadcrumb = $this->moduleService->buildBreadcrumbForRuta('acad/study');

        $view = BASE_PATH . '/app/views/acad/study.php';
        require BASE_PATH . '/app/views/layouts/main.php';
    }

    public function practice(): void
    {
        if (!PermisoService::can('acad/practice', 'ver')) {
            $this->deny();
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->handlePracticePost();

            return;
        }

        $empresaId = (int)($_SESSION['empresa_id'] ?? 0);
        $usuarioId = (int)($_SESSION['user_id'] ?? 0);
        $exerciseId = (int)($_GET['exercise_id'] ?? 0);

        $data = $this->practiceViewService->buildViewData($empresaId, $usuarioId, $exerciseId, $_GET);
        $exercise = $data['exercise'];
        $options = $data['options'];
        $lastAttempt = $data['lastAttempt'];
        $displayPrompt = $data['displayPrompt'];
        $scaffoldColumns = $data['scaffoldColumns'];
        $referenceAudios = $data['referenceAudios'];
        $audioSlotAttempts = $data['audioSlotAttempts'];
        $tongueTwisterHistory = $data['tongueTwisterHistory'];
        $dialogueRole = $data['dialogueRole'];
        $dialogueTurns = $data['dialogueTurns'];
        $categorizeCategories = $data['categorizeCategories'];
        $categorizeItems = $data['categorizeItems'];
        $spellingWords = $data['spellingWords'];
        $clockItems = $data['clockItems'];
        $numberDrillItems = $data['numberDrillItems'];

        $breadcrumb = $this->moduleService->buildBreadcrumbForRuta('acad/practice');

        $view = BASE_PATH . '/app/views/acad/practice.php';
        require BASE_PATH . '/app/views/layouts/main.php';
    }

    private function handlePracticePost(): void
    {
        if (!PermisoService::can('acad/practice', 'guardar')) {
            $this->jsonResponse(['success' => false, 'message' => 'No permission.']);

            return;
        }

        $usuarioId = (int)($_SESSION['user_id'] ?? 0);

        if (!empty($_FILES['archivo']['name'] ?? '')) {
            $result = $this->attemptService->submitSpeakingAudio($_FILES, $_POST, $_GET, $usuarioId);
        } else {
            $result = $this->attemptService->submit($_POST, $_GET, $usuarioId);
        }

        $this->jsonResponse($result);
    }

    /**
     * JSON: opciones de un ejercicio de opción múltiple (acción "configurar"
     * embebida en el CRUD genérico de acad_exercise).
     */
    public function exerciseOptions(): void
    {
        $exerciseId = (int)($_GET['exercise_id'] ?? $_POST['exercise_id'] ?? 0);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!PermisoService::can('acad_exercise', 'configurar')) {
                $this->jsonResponse(['success' => false, 'message' => 'No permission.']);

                return;
            }
            $options = json_decode((string)($_POST['options'] ?? '[]'), true);
            $result = $this->optionService->saveOptions($exerciseId, is_array($options) ? $options : [], $_GET);
            $this->jsonResponse($result);

            return;
        }

        if (!PermisoService::can('acad_exercise', 'configurar')) {
            $this->jsonResponse(['success' => false, 'message' => 'No permission.']);

            return;
        }

        $this->jsonResponse($this->optionService->listOptions($exerciseId, $_GET));
    }

    /**
     * JSON: bolsa de palabras de un ejercicio "Fill in the blanks" (acción
     * "configurar" embebida en el CRUD genérico de acad_exercise, igual que
     * exerciseOptions() para Multiple Choice).
     */
    public function exerciseWordBank(): void
    {
        $exerciseId = (int)($_GET['exercise_id'] ?? $_POST['exercise_id'] ?? 0);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!PermisoService::can('acad_exercise', 'configurar')) {
                $this->jsonResponse(['success' => false, 'message' => 'No permission.']);

                return;
            }
            $words = json_decode((string)($_POST['words'] ?? '[]'), true);
            $result = $this->optionService->saveWordBank($exerciseId, is_array($words) ? $words : [], $_GET);
            $this->jsonResponse($result);

            return;
        }

        if (!PermisoService::can('acad_exercise', 'configurar')) {
            $this->jsonResponse(['success' => false, 'message' => 'No permission.']);

            return;
        }

        $this->jsonResponse($this->optionService->listWordBank($exerciseId, $_GET));
    }

    /**
     * JSON: oraciones (SENTENCE_ORDER) de un ejercicio de ordenar palabras
     * (acción "configurar" embebida en el CRUD genérico de acad_exercise,
     * igual que exerciseOptions()/exerciseWordBank()).
     */
    public function exerciseSentenceOrder(): void
    {
        $exerciseId = (int)($_GET['exercise_id'] ?? $_POST['exercise_id'] ?? 0);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!PermisoService::can('acad_exercise', 'configurar')) {
                $this->jsonResponse(['success' => false, 'message' => 'No permission.']);

                return;
            }
            $sentences = json_decode((string)($_POST['sentences'] ?? '[]'), true);
            $distractors = json_decode((string)($_POST['distractors'] ?? '[]'), true);
            $result = $this->optionService->saveSentenceOrder(
                $exerciseId,
                is_array($sentences) ? $sentences : [],
                is_array($distractors) ? $distractors : [],
                $_GET
            );
            $this->jsonResponse($result);

            return;
        }

        if (!PermisoService::can('acad_exercise', 'configurar')) {
            $this->jsonResponse(['success' => false, 'message' => 'No permission.']);

            return;
        }

        $this->jsonResponse($this->optionService->listSentenceOrder($exerciseId, $_GET));
    }

    /**
     * JSON: turnos (DIALOGUE) de un ejercicio de diálogo/role-play (acción
     * "configurar" embebida en el CRUD genérico de acad_exercise, igual que
     * exerciseOptions()/exerciseWordBank()/exerciseSentenceOrder()).
     */
    public function exerciseDialogueTurns(): void
    {
        $exerciseId = (int)($_GET['exercise_id'] ?? $_POST['exercise_id'] ?? 0);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!PermisoService::can('acad_exercise', 'configurar')) {
                $this->jsonResponse(['success' => false, 'message' => 'No permission.']);

                return;
            }
            $turns = json_decode((string)($_POST['turns'] ?? '[]'), true);
            $result = $this->optionService->saveDialogueTurns($exerciseId, is_array($turns) ? $turns : [], $_GET);
            $this->jsonResponse($result);

            return;
        }

        if (!PermisoService::can('acad_exercise', 'configurar')) {
            $this->jsonResponse(['success' => false, 'message' => 'No permission.']);

            return;
        }

        $this->jsonResponse($this->optionService->listDialogueTurns($exerciseId, $_GET));
    }

    /**
     * JSON: enunciados (TRUE_FALSE_FIX) de un ejercicio de verdadero/falso
     * con corrección (acción "configurar" embebida en el CRUD genérico de
     * acad_exercise, igual que exerciseOptions()/exerciseWordBank()/
     * exerciseSentenceOrder()/exerciseDialogueTurns()).
     */
    public function exerciseTrueFalseStatements(): void
    {
        $exerciseId = (int)($_GET['exercise_id'] ?? $_POST['exercise_id'] ?? 0);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!PermisoService::can('acad_exercise', 'configurar')) {
                $this->jsonResponse(['success' => false, 'message' => 'No permission.']);

                return;
            }
            $statements = json_decode((string)($_POST['statements'] ?? '[]'), true);
            $result = $this->optionService->saveTrueFalseStatements($exerciseId, is_array($statements) ? $statements : [], $_GET);
            $this->jsonResponse($result);

            return;
        }

        if (!PermisoService::can('acad_exercise', 'configurar')) {
            $this->jsonResponse(['success' => false, 'message' => 'No permission.']);

            return;
        }

        $this->jsonResponse($this->optionService->listTrueFalseStatements($exerciseId, $_GET));
    }

    /**
     * JSON: categorías e items (CATEGORIZE) de un ejercicio de clasificar
     * palabras/frases en categorías (acción "configurar" embebida en el
     * CRUD genérico de acad_exercise, igual que las demás exerciseX()).
     */
    public function exerciseCategorize(): void
    {
        $exerciseId = (int)($_GET['exercise_id'] ?? $_POST['exercise_id'] ?? 0);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!PermisoService::can('acad_exercise', 'configurar')) {
                $this->jsonResponse(['success' => false, 'message' => 'No permission.']);

                return;
            }
            $categories = json_decode((string)($_POST['categories'] ?? '[]'), true);
            $items = json_decode((string)($_POST['items'] ?? '[]'), true);
            $result = $this->optionService->saveCategorize(
                $exerciseId,
                is_array($categories) ? $categories : [],
                is_array($items) ? $items : [],
                $_GET
            );
            $this->jsonResponse($result);

            return;
        }

        if (!PermisoService::can('acad_exercise', 'configurar')) {
            $this->jsonResponse(['success' => false, 'message' => 'No permission.']);

            return;
        }

        $this->jsonResponse($this->optionService->listCategorize($exerciseId, $_GET));
    }

    /**
     * JSON: palabras (SPELLING) de un ejercicio de deletrear (acción
     * "configurar" embebida en el CRUD genérico de acad_exercise, igual
     * que las demás exerciseX()). El audio por palabra se genera/borra
     * aparte vía exerciseReferenceAudio (flag generate_spelling).
     */
    public function exerciseSpellingWords(): void
    {
        $exerciseId = (int)($_GET['exercise_id'] ?? $_POST['exercise_id'] ?? 0);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!PermisoService::can('acad_exercise', 'configurar')) {
                $this->jsonResponse(['success' => false, 'message' => 'No permission.']);

                return;
            }
            $words = json_decode((string)($_POST['words'] ?? '[]'), true);
            $result = $this->optionService->saveSpellingWords($exerciseId, is_array($words) ? $words : [], $_GET);
            $this->jsonResponse($result);

            return;
        }

        if (!PermisoService::can('acad_exercise', 'configurar')) {
            $this->jsonResponse(['success' => false, 'message' => 'No permission.']);

            return;
        }

        $this->jsonResponse($this->optionService->listSpellingWords($exerciseId, $_GET));
    }

    /**
     * JSON: items (CLOCK) de un ejercicio de decir la hora (acción
     * "configurar" embebida en el CRUD genérico de acad_exercise, igual
     * que las demás exerciseX()). El audio por item se genera/borra aparte
     * vía exerciseReferenceAudio (flag generate_clock).
     */
    public function exerciseClockItems(): void
    {
        $exerciseId = (int)($_GET['exercise_id'] ?? $_POST['exercise_id'] ?? 0);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!PermisoService::can('acad_exercise', 'configurar')) {
                $this->jsonResponse(['success' => false, 'message' => 'No permission.']);

                return;
            }
            $items = json_decode((string)($_POST['items'] ?? '[]'), true);
            $result = $this->optionService->saveClockItems($exerciseId, is_array($items) ? $items : [], $_GET);
            $this->jsonResponse($result);

            return;
        }

        if (!PermisoService::can('acad_exercise', 'configurar')) {
            $this->jsonResponse(['success' => false, 'message' => 'No permission.']);

            return;
        }

        $this->jsonResponse($this->optionService->listClockItems($exerciseId, $_GET));
    }

    /**
     * JSON: items (NUMBER_DRILL) de un ejercicio de práctica de números
     * (acción "configurar" embebida en el CRUD genérico de acad_exercise,
     * igual que las demás exerciseX()). El audio por item se genera/borra
     * aparte vía exerciseReferenceAudio (flag generate_number_drill).
     */
    public function exerciseNumberDrillItems(): void
    {
        $exerciseId = (int)($_GET['exercise_id'] ?? $_POST['exercise_id'] ?? 0);

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!PermisoService::can('acad_exercise', 'configurar')) {
                $this->jsonResponse(['success' => false, 'message' => 'No permission.']);

                return;
            }
            $items = json_decode((string)($_POST['items'] ?? '[]'), true);
            $result = $this->optionService->saveNumberDrillItems($exerciseId, is_array($items) ? $items : [], $_GET);
            $this->jsonResponse($result);

            return;
        }

        if (!PermisoService::can('acad_exercise', 'configurar')) {
            $this->jsonResponse(['success' => false, 'message' => 'No permission.']);

            return;
        }

        $this->jsonResponse($this->optionService->listNumberDrillItems($exerciseId, $_GET));
    }

    /**
     * JSON: audios de referencia de un ejercicio (N por ejercicio).
     * GET lista, POST con "archivo" agrega uno nuevo (grabado o subido),
     * POST con "generate_text" lo genera con texto a voz, POST con
     * "generate_dialogue" regenera TODOS los turnos de un DIALOGUE con dos
     * voces (una por rol), POST con "delete_id" borra uno existente.
     */
    public function exerciseReferenceAudio(): void
    {
        if (!PermisoService::can('acad_exercise', 'configurar')) {
            $this->jsonResponse(['success' => false, 'message' => 'No permission.']);

            return;
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            if (!empty($_POST['delete_id'] ?? '')) {
                $this->jsonResponse($this->exerciseService->deleteReferenceAudio($_POST, $_GET));

                return;
            }

            if (!empty($_POST['generate_dialogue'] ?? '')) {
                $this->jsonResponse($this->exerciseService->generateDialogueAudio($_POST, $_GET));

                return;
            }

            if (!empty($_POST['generate_spelling'] ?? '')) {
                $this->jsonResponse($this->exerciseService->generateSpellingAudio($_POST, $_GET));

                return;
            }

            if (!empty($_POST['generate_clock'] ?? '')) {
                $this->jsonResponse($this->exerciseService->generateClockAudio($_POST, $_GET));

                return;
            }

            if (!empty($_POST['generate_number_drill'] ?? '')) {
                $this->jsonResponse($this->exerciseService->generateNumberDrillAudio($_POST, $_GET));

                return;
            }

            if (!empty($_POST['generate_text'] ?? '')) {
                $this->jsonResponse($this->exerciseService->generateReferenceAudio($_POST, $_GET));

                return;
            }

            $this->jsonResponse($this->exerciseService->addReferenceAudio($_FILES, $_POST, $_GET));

            return;
        }

        $exerciseId = (int)($_GET['exercise_id'] ?? 0);
        $this->jsonResponse($this->exerciseService->listReferenceAudios($_GET, $exerciseId));
    }

    /**
     * JSON: catálogo de TODOS los audios de referencia del módulo (no solo
     * los de un ejercicio), para la "biblioteca de audios" del admin. GET
     * lista (filtros opcionales unit_id/lesson_id/q); POST con
     * source_audio_id + target_exercise_id vincula uno existente al destino.
     */
    public function audioLibrary(): void
    {
        if (!PermisoService::can('acad_exercise', 'configurar')) {
            $this->jsonResponse(['success' => false, 'message' => 'No permission.']);

            return;
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->jsonResponse($this->exerciseService->linkReferenceAudio($_POST, $_GET));

            return;
        }

        $this->jsonResponse($this->exerciseService->audioLibrary($_GET));
    }

    /**
     * Entrega la grabación de voz de un intento (?url=acad/audioIntento/ID).
     * La autorización (dueño o quien califica, misma empresa) vive en
     * AcadAttemptService; aquí solo se emiten las cabeceras HTTP. Soporta
     * Range porque Safari no reproduce audio sin respuestas 206.
     */
    public function audioIntento(string $id = '0'): void
    {
        $audio = $this->attemptService->getAttemptAudioForSession((int)$id);
        if ($audio === null) {
            http_response_code(404);
            exit;
        }

        $data = $audio['data'];
        $total = strlen($data);
        $inicio = 0;
        $fin = $total - 1;
        $status = 200;
        if (preg_match('/^bytes=(\d*)-(\d*)$/', (string)($_SERVER['HTTP_RANGE'] ?? ''), $m) && ($m[1] !== '' || $m[2] !== '')) {
            if ($m[1] === '') {
                $inicio = max(0, $total - (int)$m[2]);
            } else {
                $inicio = (int)$m[1];
                $fin = $m[2] !== '' ? min((int)$m[2], $total - 1) : $fin;
            }
            if ($inicio > $fin || $inicio >= $total) {
                http_response_code(416);
                header('Content-Range: bytes */' . $total);
                exit;
            }
            $status = 206;
            header('Content-Range: bytes ' . $inicio . '-' . $fin . '/' . $total);
        }

        http_response_code($status);
        header('Content-Type: ' . $audio['mime']);
        header('Accept-Ranges: bytes');
        header('Content-Length: ' . ($fin - $inicio + 1));
        header('Cache-Control: private, no-store');
        header('X-Content-Type-Options: nosniff');
        echo substr($data, $inicio, $fin - $inicio + 1);
        exit;
    }

    public function grading(): void
    {
        if (!PermisoService::can('acad/grading', 'ver')) {
            $this->deny();
        }

        if ($_SERVER['REQUEST_METHOD'] === 'POST') {
            $this->handleGradingPost();

            return;
        }

        $empresaId = (int)($_SESSION['empresa_id'] ?? 0);
        $pending = $this->attemptService->listPending($empresaId);

        $breadcrumb = $this->moduleService->buildBreadcrumbForRuta('acad/grading');

        $view = BASE_PATH . '/app/views/acad/grading.php';
        require BASE_PATH . '/app/views/layouts/main.php';
    }

    private function handleGradingPost(): void
    {
        if (!PermisoService::can('acad/grading', 'guardar')) {
            $this->jsonResponse(['success' => false, 'message' => 'No permission.']);

            return;
        }

        $attemptId = (int)($_POST['attempt_id'] ?? 0);
        $calificadorId = (int)($_SESSION['user_id'] ?? 0);
        $result = $this->attemptService->grade($attemptId, $_POST, $_GET, $calificadorId);
        $this->jsonResponse($result);
    }

    public function progress(): void
    {
        if (!PermisoService::can('acad/progress', 'ver')) {
            $this->deny();
        }

        $data = $this->progressService->teacherProgress($_GET);
        $students = $data['students'] ?? [];

        $breadcrumb = $this->moduleService->buildBreadcrumbForRuta('acad/progress');

        $view = BASE_PATH . '/app/views/acad/progress.php';
        require BASE_PATH . '/app/views/layouts/main.php';
    }

    public function myprogress(): void
    {
        if (!PermisoService::can('acad/myprogress', 'ver')) {
            $this->deny();
        }

        $usuarioId = (int)($_SESSION['user_id'] ?? 0);
        $data = $this->progressService->studentProgress($_GET, $usuarioId);
        $enrolment = $data['enrolment'] ?? null;
        $bySkill = $data['bySkill'] ?? [];

        $breadcrumb = $this->moduleService->buildBreadcrumbForRuta('acad/myprogress');

        $view = BASE_PATH . '/app/views/acad/my_progress.php';
        require BASE_PATH . '/app/views/layouts/main.php';
    }

    private function deny(): void
    {
        $_SESSION['flash_notice'] = 'No tiene permiso para esta acción de Academic.';
        header('Location: ?url=dashboard');
        exit;
    }

    private function jsonResponse(array $payload): void
    {
        header('Content-Type: application/json; charset=utf-8');
        echo json_encode($payload, JSON_UNESCAPED_UNICODE);
    }
}
