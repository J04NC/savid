/* ============================================================
   Academic — ejercicio "decir la hora" (CLOCK).

   Reutiliza acad_exercise_option (cada fila = una hora a identificar)
   y acad_exercise_reference_audio (un audio TTS por item, emparejado
   por `orden`, igual que SPELLING/DIALOGUE) — sin tablas nuevas, sin
   columnas nuevas.

   Modelo:
     - acad_exercise_option: texto_en = la frase que se sintetiza por
       TTS (ej. "It's four fifteen.") — NUNCA se muestra al estudiante,
       solo se escucha (igual que SPELLING); blank_index = hora y
       minuto correctos codificados como hora*100+minuto (hora 1..12,
       minuto 0..59; ej. 4:15 -> 415); orden = orden de aparicion del
       item, empareja con acad_exercise_reference_audio.orden del
       mismo ejercicio para saber que audio dicta este tiempo;
       es_correcta = sin uso (siempre true).
     - Respuesta del estudiante: escribe la hora en formato digital
       (ej. "4:15"); se compara, ya separada en hora/minuto, contra el
       blank_index decodificado.
     - Calificacion: automatica al instante, igual que Spelling.
============================================================ */

ALTER TABLE `acad_exercise_option`
    MODIFY COLUMN `blank_index` SMALLINT UNSIGNED NULL COMMENT
        'Significado segun exercise_type de la fila padre (acad_exercise.exercise_type_codigo): FILL_BLANKS = hueco (1..N) que esta palabra resuelve en el prompt, NULL = senuelo. SENTENCE_ORDER = numero de oracion (1..N) a la que pertenece la palabra, NULL = senuelo no asignado a ninguna oracion. DIALOGUE = rol/hablante del turno (1 o 2), nunca NULL para este tipo. CATEGORIZE = numero de categoria correcta (1..N) del item, NULL = esta fila es una categoria (no un item). CLOCK = hora y minuto correctos codificados como hora*100+minuto (hora 1..12, minuto 0..59; ej. 4:15 -> 415). MULTIPLE_CHOICE/TRUE_FALSE_FIX/SPELLING = no se usa (siempre NULL).',
    MODIFY COLUMN `orden` SMALLINT NOT NULL COMMENT
        'Significado segun exercise_type: MULTIPLE_CHOICE/FILL_BLANKS/TRUE_FALSE_FIX = orden de aparicion/insercion (sin efecto en la calificacion). SENTENCE_ORDER = posicion correcta (1..N) de la palabra dentro de su oracion (blank_index) — SI es la respuesta correcta. DIALOGUE = numero de turno (1..N) en la conversacion; hace pareja con acad_exercise_reference_audio.orden del mismo ejercicio para saber que audio TTS narra este turno. CATEGORIZE = orden de edicion en el admin (de la categoria si blank_index es NULL, o del item si no) — sin efecto en la calificacion, el estudiante ve los items mezclados al azar. SPELLING/CLOCK = orden de aparicion del item (1..N); hace pareja con acad_exercise_reference_audio.orden del mismo ejercicio para saber que audio TTS dicta esta palabra/hora, igual que DIALOGUE.';

/* Un tipo de ejercicio CLOCK por cada empresa que ya tenga el
   catalogo Academic (mismo patron de alta que SPELLING/CATEGORIZE). */
INSERT INTO acad_exercise_type (empresa_id, codigo, nombre_en, skill_id, orden, estado_id, created_at)
SELECT s.empresa_id, 'CLOCK', 'Telling time', s.id, 110, 1, NOW(3)
FROM acad_skill s
WHERE s.codigo = 'LISTENING'
  AND NOT EXISTS (
      SELECT 1 FROM acad_exercise_type t WHERE t.empresa_id = s.empresa_id AND t.codigo = 'CLOCK'
  );
