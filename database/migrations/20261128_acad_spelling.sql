/* ============================================================
   Academic — ejercicio "deletrear" (SPELLING).

   Reutiliza acad_exercise_option (cada fila = una palabra a deletrear)
   y acad_exercise_reference_audio (un audio TTS por palabra, emparejado
   por `orden` igual que DIALOGUE) — sin tablas nuevas, sin columnas
   nuevas.

   Modelo:
     - acad_exercise_option: orden = orden de aparicion de la palabra
       (1..N), empareja con acad_exercise_reference_audio.orden del
       mismo ejercicio para saber que audio dicta esta palabra; texto_en
       = la palabra correcta; es_correcta = sin uso (siempre true);
       blank_index = sin uso (siempre NULL).
     - acad_exercise_reference_audio: se regenera en bloque desde el
       editor de admin (boton "Generate audio for all words", igual que
       DIALOGUE) con texto_en = NULL — a diferencia de DIALOGUE, aqui
       NO se guarda la palabra como etiqueta porque eso delataria la
       respuesta antes de intentar deletrearla.
     - Calificacion: automatica al instante (comparacion exacta,
       sin distinguir mayusculas/minusculas, de lo que escribio el
       estudiante contra texto_en), igual que Fill in the blanks.
============================================================ */

ALTER TABLE `acad_exercise_option`
    MODIFY COLUMN `blank_index` SMALLINT UNSIGNED NULL COMMENT
        'Significado segun exercise_type de la fila padre (acad_exercise.exercise_type_codigo): FILL_BLANKS = hueco (1..N) que esta palabra resuelve en el prompt, NULL = senuelo. SENTENCE_ORDER = numero de oracion (1..N) a la que pertenece la palabra, NULL = senuelo no asignado a ninguna oracion. DIALOGUE = rol/hablante del turno (1 o 2), nunca NULL para este tipo. CATEGORIZE = numero de categoria correcta (1..N) del item, NULL = esta fila es una categoria (no un item). MULTIPLE_CHOICE/TRUE_FALSE_FIX/SPELLING = no se usa (siempre NULL).',
    MODIFY COLUMN `orden` SMALLINT NOT NULL COMMENT
        'Significado segun exercise_type: MULTIPLE_CHOICE/FILL_BLANKS/TRUE_FALSE_FIX = orden de aparicion/insercion (sin efecto en la calificacion). SENTENCE_ORDER = posicion correcta (1..N) de la palabra dentro de su oracion (blank_index) — SI es la respuesta correcta. DIALOGUE = numero de turno (1..N) en la conversacion; hace pareja con acad_exercise_reference_audio.orden del mismo ejercicio para saber que audio TTS narra este turno. CATEGORIZE = orden de edicion en el admin (de la categoria si blank_index es NULL, o del item si no) — sin efecto en la calificacion, el estudiante ve los items mezclados al azar. SPELLING = orden de aparicion de la palabra (1..N); hace pareja con acad_exercise_reference_audio.orden del mismo ejercicio para saber que audio TTS dicta esta palabra, igual que DIALOGUE.';

/* Un tipo de ejercicio SPELLING por cada empresa que ya tenga el
   catalogo Academic (mismo patron de alta que CATEGORIZE/TRUE_FALSE_FIX). */
INSERT INTO acad_exercise_type (empresa_id, codigo, nombre_en, skill_id, orden, estado_id, created_at)
SELECT s.empresa_id, 'SPELLING', 'Spelling', s.id, 100, 1, NOW(3)
FROM acad_skill s
WHERE s.codigo = 'LISTENING'
  AND NOT EXISTS (
      SELECT 1 FROM acad_exercise_type t WHERE t.empresa_id = s.empresa_id AND t.codigo = 'SPELLING'
  );
