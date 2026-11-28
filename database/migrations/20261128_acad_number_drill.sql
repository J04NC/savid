/* ============================================================
   Academic — ejercicio "práctica de números" (NUMBER_DRILL).

   Reutiliza acad_exercise_option (cada fila = un número a identificar)
   y acad_exercise_reference_audio (un audio TTS por item, emparejado
   por `orden`, igual que SPELLING/CLOCK) — sin tablas nuevas, sin
   columnas nuevas.

   Modelo:
     - acad_exercise_option: texto_en = la frase en palabras que se
       sintetiza por TTS (ej. "two hundred and fifty-three.") — NUNCA
       se muestra al estudiante, solo se escucha (igual que SPELLING/
       CLOCK); blank_index = el número correcto en digitos (0..65535,
       cardinal u ordinal, segun lo que necesite el ejercicio); orden =
       orden de aparicion del item, empareja con
       acad_exercise_reference_audio.orden del mismo ejercicio.
     - Respuesta del estudiante: escribe el numero en digitos (ej.
       "253"); se extraen solo los digitos de lo escrito (tolera "21st",
       "the 253") y se compara contra blank_index.
     - Calificacion: automatica al instante, igual que Spelling/Clock.
============================================================ */

ALTER TABLE `acad_exercise_option`
    MODIFY COLUMN `blank_index` SMALLINT UNSIGNED NULL COMMENT
        'Significado segun exercise_type de la fila padre (acad_exercise.exercise_type_codigo): FILL_BLANKS = hueco (1..N) que esta palabra resuelve en el prompt, NULL = senuelo. SENTENCE_ORDER = numero de oracion (1..N) a la que pertenece la palabra, NULL = senuelo no asignado a ninguna oracion. DIALOGUE = rol/hablante del turno (1 o 2), nunca NULL para este tipo. CATEGORIZE = numero de categoria correcta (1..N) del item, NULL = esta fila es una categoria (no un item). CLOCK = hora y minuto correctos codificados como hora*100+minuto (hora 1..12, minuto 0..59; ej. 4:15 -> 415). NUMBER_DRILL = el numero correcto en digitos (0..65535). MULTIPLE_CHOICE/TRUE_FALSE_FIX/SPELLING = no se usa (siempre NULL).',
    MODIFY COLUMN `orden` SMALLINT NOT NULL COMMENT
        'Significado segun exercise_type: MULTIPLE_CHOICE/FILL_BLANKS/TRUE_FALSE_FIX = orden de aparicion/insercion (sin efecto en la calificacion). SENTENCE_ORDER = posicion correcta (1..N) de la palabra dentro de su oracion (blank_index) — SI es la respuesta correcta. DIALOGUE = numero de turno (1..N) en la conversacion; hace pareja con acad_exercise_reference_audio.orden del mismo ejercicio para saber que audio TTS narra este turno. CATEGORIZE = orden de edicion en el admin (de la categoria si blank_index es NULL, o del item si no) — sin efecto en la calificacion, el estudiante ve los items mezclados al azar. SPELLING/CLOCK/NUMBER_DRILL = orden de aparicion del item (1..N); hace pareja con acad_exercise_reference_audio.orden del mismo ejercicio para saber que audio TTS dicta esta palabra/hora/numero, igual que DIALOGUE.';

/* Un tipo de ejercicio NUMBER_DRILL por cada empresa que ya tenga el
   catalogo Academic (mismo patron de alta que CLOCK/SPELLING). */
INSERT INTO acad_exercise_type (empresa_id, codigo, nombre_en, skill_id, orden, estado_id, created_at)
SELECT s.empresa_id, 'NUMBER_DRILL', 'Number drill', s.id, 120, 1, NOW(3)
FROM acad_skill s
WHERE s.codigo = 'LISTENING'
  AND NOT EXISTS (
      SELECT 1 FROM acad_exercise_type t WHERE t.empresa_id = s.empresa_id AND t.codigo = 'NUMBER_DRILL'
  );
