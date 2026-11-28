/* ============================================================
   Academic — ejercicio "clasificar en categorías" (CATEGORIZE).

   Reutiliza acad_exercise_option otra vez — sin tablas nuevas, sin
   columnas nuevas. Mismo patrón de DIALOGUE/SENTENCE_ORDER: blank_index
   cambia de significado según exercise_type.

   Modelo:
     - Fila "categoría": blank_index = NULL, texto_en = la etiqueta de la
       categoría (ej. "Food", "Clothes"), orden = posición de la categoría
       (1a, 2a, ... — define a qué número de categoría se refieren las
       filas "item" más abajo).
     - Fila "item": blank_index = número de categoría correcta (1..N,
       contando las filas "categoría" en su propio orden), texto_en = la
       palabra/frase a clasificar, orden = solo orden de edición en el
       admin (sin efecto en la calificación, el estudiante las ve
       mezcladas al azar).
     - Calificación: automática al instante (proporción de items bien
       clasificados), igual que FILL_BLANKS/SENTENCE_ORDER — no hay
       componente de texto libre que requiera revisión del profesor.
============================================================ */

ALTER TABLE `acad_exercise_option`
    MODIFY COLUMN `blank_index` SMALLINT UNSIGNED NULL COMMENT
        'Significado segun exercise_type de la fila padre (acad_exercise.exercise_type_codigo): FILL_BLANKS = hueco (1..N) que esta palabra resuelve en el prompt, NULL = senuelo. SENTENCE_ORDER = numero de oracion (1..N) a la que pertenece la palabra, NULL = senuelo no asignado a ninguna oracion. DIALOGUE = rol/hablante del turno (1 o 2), nunca NULL para este tipo. CATEGORIZE = numero de categoria correcta (1..N) del item, NULL = esta fila es una categoria (no un item). MULTIPLE_CHOICE/TRUE_FALSE_FIX = no se usa (siempre NULL).',
    MODIFY COLUMN `orden` SMALLINT NOT NULL COMMENT
        'Significado segun exercise_type: MULTIPLE_CHOICE/FILL_BLANKS/TRUE_FALSE_FIX = orden de aparicion/insercion (sin efecto en la calificacion). SENTENCE_ORDER = posicion correcta (1..N) de la palabra dentro de su oracion (blank_index) — SI es la respuesta correcta. DIALOGUE = numero de turno (1..N) en la conversacion; hace pareja con acad_exercise_reference_audio.orden del mismo ejercicio para saber que audio TTS narra este turno. CATEGORIZE = orden de edicion en el admin (de la categoria si blank_index es NULL, o del item si no) — sin efecto en la calificacion, el estudiante ve los items mezclados al azar.';

/* Un tipo de ejercicio CATEGORIZE por cada empresa que ya tenga el
   catalogo Academic (mismo patron de alta que TRUE_FALSE_FIX). */
INSERT INTO acad_exercise_type (empresa_id, codigo, nombre_en, skill_id, orden, estado_id, created_at)
SELECT s.empresa_id, 'CATEGORIZE', 'Categorize', s.id, 90, 1, NOW(3)
FROM acad_skill s
WHERE s.codigo = 'READING'
  AND NOT EXISTS (
      SELECT 1 FROM acad_exercise_type t WHERE t.empresa_id = s.empresa_id AND t.codigo = 'CATEGORIZE'
  );
