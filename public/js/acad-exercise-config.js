(function () {
    "use strict";

    function qs(sel, ctx) {
        return (ctx || document).querySelector(sel);
    }

    function escapeHtml(s) {
        var d = document.createElement("div");
        d.textContent = s || "";
        return d.innerHTML;
    }

    /**
     * Safari no soporta WebM: MediaRecorder sin mimeType explícito produce
     * audio/mp4 (AAC) ahí, no audio/webm como en Chrome/Android. Hay que
     * nombrar el archivo según el tipo real reportado por el navegador, no
     * asumir siempre webm (ver misma lógica en acad-practice.js).
     */
    function extensionForMime(mime) {
        mime = (mime || "").split(";")[0].trim().toLowerCase();
        var map = {
            "audio/mpeg": "mp3",
            "audio/mp4": "m4a",
            "audio/x-m4a": "m4a",
            "audio/webm": "webm",
            "video/webm": "webm",
            "audio/ogg": "ogg",
            "application/ogg": "ogg",
            "audio/wav": "wav",
            "audio/x-wav": "wav",
        };
        return map[mime] || "webm";
    }

    function currentExerciseId() {
        var hid = document.getElementById("crud_id");
        var id = hid ? parseInt(hid.value, 10) : 0;
        return isNaN(id) ? 0 : id;
    }

    function currentExerciseTypeCode() {
        var sel = qs('[name="exercise_type_id"]');
        if (!sel || sel.selectedIndex < 0) return "";
        var opt = sel.options[sel.selectedIndex];
        return opt ? (opt.textContent || "").trim() : "";
    }

    function ensurePanel(form) {
        var panel = document.getElementById("acadExercisePanel");
        if (panel) return panel;

        panel = document.createElement("div");
        panel.id = "acadExercisePanel";
        panel.className = "crud-form-section";
        panel.style.marginTop = "16px";
        panel.style.display = "none";

        var toolbar = form.querySelector(".crud-toolbar") || form.querySelector(".form-toolbar");
        if (toolbar && toolbar.parentNode) {
            toolbar.parentNode.insertBefore(panel, toolbar);
        } else {
            form.appendChild(panel);
        }

        return panel;
    }

    function renderNote(panel, text) {
        panel.innerHTML = "<p class=\"crud-hint\">" + text + "</p>";
    }

    function ensureSections(panel) {
        if (!qs("#acadReferenceAudioSection", panel)) {
            panel.innerHTML =
                '<div id="acadReferenceAudioSection"></div>' +
                '<div id="acadOptionsSection" style="margin-top:20px;"></div>';
        }

        return {
            audio: qs("#acadReferenceAudioSection", panel),
            options: qs("#acadOptionsSection", panel),
        };
    }

    function renderOptionsEditor(container, exerciseId) {
        container.innerHTML =
            "<h3>Multiple choice options</h3>" +
            "<div id=\"acadOptionsList\"></div>" +
            "<button type=\"button\" id=\"acadOptionAdd\" class=\"sgd-doc-btn\">＋ Add option</button> " +
            "<button type=\"button\" id=\"acadOptionsSave\" class=\"sgd-doc-btn sgd-doc-btn-primary\">Save options</button> " +
            "<span id=\"acadOptionsStatus\"></span>";

        var list = qs("#acadOptionsList", container);

        function addRow(texto, esCorrecta) {
            var row = document.createElement("div");
            row.className = "acad-option-row";
            row.style.margin = "6px 0";
            row.innerHTML =
                '<input type="checkbox" class="acad-option-correct"' + (esCorrecta ? " checked" : "") + '> ' +
                '<input type="text" class="acad-option-text form-input" style="width:60%" placeholder="Option text (English)" value="">' +
                ' <button type="button" class="acad-option-remove sgd-doc-btn sgd-doc-btn-danger">✕</button>';
            row.querySelector(".acad-option-text").value = texto || "";
            row.querySelector(".acad-option-remove").addEventListener("click", function () {
                row.remove();
            });
            list.appendChild(row);
        }

        fetch("?url=acad/exerciseOptions&exercise_id=" + exerciseId)
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data.success && Array.isArray(data.options) && data.options.length) {
                    data.options.forEach(function (o) { addRow(o.texto_en, o.es_correcta); });
                } else {
                    addRow("", false);
                    addRow("", false);
                }
            })
            .catch(function () { addRow("", false); addRow("", false); });

        qs("#acadOptionAdd", container).addEventListener("click", function () { addRow("", false); });

        qs("#acadOptionsSave", container).addEventListener("click", function () {
            var options = [];
            list.querySelectorAll(".acad-option-row").forEach(function (row) {
                options.push({
                    texto_en: row.querySelector(".acad-option-text").value,
                    es_correcta: row.querySelector(".acad-option-correct").checked,
                });
            });

            var status = qs("#acadOptionsStatus", container);
            status.textContent = "Saving...";

            var body = new URLSearchParams();
            body.set("exercise_id", String(exerciseId));
            body.set("options", JSON.stringify(options));

            fetch("?url=acad/exerciseOptions", { method: "POST", body: body })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    status.textContent = data.message || (data.success ? "Saved." : "Error.");
                })
                .catch(function () { status.textContent = "Network error."; });
        });
    }

    /**
     * Bolsa de palabras de un ejercicio "Fill in the blanks": cada fila es una
     * palabra + el hueco (1..N) que resuelve, vacío = señuelo. Incluye un
     * contador en vivo de "___" detectados en el campo Prompt del propio
     * formulario, para que el admin vea si su bolsa cubre todos los huecos
     * antes de guardar (la validación real la hace el backend igual).
     */
    function renderWordBankEditor(container, exerciseId, form) {
        container.innerHTML =
            "<h3>Word bank (Fill in the blanks)</h3>" +
            '<p class="crud-hint" id="acadWordBankBlankCount"></p>' +
            "<div id=\"acadWordBankList\"></div>" +
            "<button type=\"button\" id=\"acadWordAdd\" class=\"sgd-doc-btn\">＋ Add word</button> " +
            "<button type=\"button\" id=\"acadWordBankSave\" class=\"sgd-doc-btn sgd-doc-btn-primary\">Save word bank</button> " +
            "<span id=\"acadWordBankStatus\"></span>";

        var list = qs("#acadWordBankList", container);
        var blankCountEl = qs("#acadWordBankBlankCount", container);
        var promptField = qs('[name="prompt_en"]', form);

        function updateBlankCount() {
            if (!blankCountEl) return;
            var text = promptField ? (promptField.value || "") : "";
            var count = (text.match(/___/g) || []).length;
            blankCountEl.textContent = "Detected " + count + " blank" + (count === 1 ? "" : "s") + " (___) in the Prompt.";
        }

        if (promptField) {
            promptField.addEventListener("input", updateBlankCount);
        }
        updateBlankCount();

        function addRow(texto, blankIndex) {
            var row = document.createElement("div");
            row.className = "acad-word-row";
            row.style.margin = "6px 0";
            row.innerHTML =
                '<input type="text" class="acad-word-text form-input" style="width:50%" placeholder="Word or phrase (English)" value="">' +
                ' <input type="number" class="acad-word-blank form-input" style="width:90px" min="1" placeholder="Blank #" value="">' +
                ' <button type="button" class="acad-word-remove sgd-doc-btn sgd-doc-btn-danger">✕</button>';
            row.querySelector(".acad-word-text").value = texto || "";
            row.querySelector(".acad-word-blank").value = blankIndex !== null && blankIndex !== undefined ? blankIndex : "";
            row.querySelector(".acad-word-remove").addEventListener("click", function () {
                row.remove();
            });
            list.appendChild(row);
        }

        fetch("?url=acad/exerciseWordBank&exercise_id=" + exerciseId)
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data.success && Array.isArray(data.words) && data.words.length) {
                    data.words.forEach(function (w) { addRow(w.texto_en, w.blank_index); });
                } else {
                    addRow("", 1);
                    addRow("", "");
                }
            })
            .catch(function () { addRow("", 1); addRow("", ""); });

        qs("#acadWordAdd", container).addEventListener("click", function () { addRow("", ""); });

        qs("#acadWordBankSave", container).addEventListener("click", function () {
            var words = [];
            list.querySelectorAll(".acad-word-row").forEach(function (row) {
                var blankVal = row.querySelector(".acad-word-blank").value;
                words.push({
                    texto_en: row.querySelector(".acad-word-text").value,
                    blank_index: blankVal === "" ? null : parseInt(blankVal, 10),
                });
            });

            var status = qs("#acadWordBankStatus", container);
            status.textContent = "Saving...";

            var body = new URLSearchParams();
            body.set("exercise_id", String(exerciseId));
            body.set("words", JSON.stringify(words));

            fetch("?url=acad/exerciseWordBank", { method: "POST", body: body })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    status.textContent = data.message || (data.success ? "Saved." : "Error.");
                })
                .catch(function () { status.textContent = "Network error."; });
        });
    }

    /**
     * "Sentence order": el admin escribe cada oración como texto plano (se
     * tokeniza por espacios en el backend, no hay que capturar palabra por
     * palabra ni su posición a mano) más una bolsa opcional de palabras
     * señuelo compartida por todo el ejercicio.
     */
    function renderSentenceOrderEditor(container, exerciseId) {
        container.innerHTML =
            "<h3>Sentence order</h3>" +
            '<p class="crud-hint">Write each sentence in the correct order, as plain text — it will be split into words automatically.</p>' +
            "<div id=\"acadSentenceList\"></div>" +
            "<button type=\"button\" id=\"acadSentenceAdd\" class=\"sgd-doc-btn\">＋ Add sentence</button><br><br>" +
            '<label class="crud-hint">Distractor words (comma-separated, optional):</label><br>' +
            '<input type="text" id="acadSentenceDistractors" class="form-input" style="width:80%" placeholder="e.g. are, plays, forest"><br><br>' +
            "<button type=\"button\" id=\"acadSentenceOrderSave\" class=\"sgd-doc-btn sgd-doc-btn-primary\">Save sentences</button> " +
            "<span id=\"acadSentenceOrderSaveStatus\"></span>";

        var list = qs("#acadSentenceList", container);
        var distractorsInput = qs("#acadSentenceDistractors", container);

        function addRow(text) {
            var row = document.createElement("div");
            row.className = "acad-sentence-row";
            row.style.margin = "6px 0";
            row.innerHTML =
                '<input type="text" class="acad-sentence-text form-input" style="width:70%" placeholder="e.g. I read books at home" value="">' +
                ' <button type="button" class="acad-sentence-remove sgd-doc-btn sgd-doc-btn-danger">✕</button>';
            row.querySelector(".acad-sentence-text").value = text || "";
            row.querySelector(".acad-sentence-remove").addEventListener("click", function () {
                row.remove();
            });
            list.appendChild(row);
        }

        fetch("?url=acad/exerciseSentenceOrder&exercise_id=" + exerciseId)
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data.success && Array.isArray(data.sentences) && data.sentences.length) {
                    data.sentences.forEach(function (s) { addRow(s); });
                } else {
                    addRow("");
                }
                if (data.success && Array.isArray(data.distractors)) {
                    distractorsInput.value = data.distractors.map(function (d) { return d.texto_en; }).join(", ");
                }
            })
            .catch(function () { addRow(""); });

        qs("#acadSentenceAdd", container).addEventListener("click", function () { addRow(""); });

        qs("#acadSentenceOrderSave", container).addEventListener("click", function () {
            var sentences = [];
            list.querySelectorAll(".acad-sentence-text").forEach(function (input) {
                var v = input.value.trim();
                if (v) sentences.push(v);
            });
            var distractors = (distractorsInput.value || "")
                .split(",")
                .map(function (w) { return w.trim(); })
                .filter(function (w) { return w !== ""; });

            var status = qs("#acadSentenceOrderSaveStatus", container);
            status.textContent = "Saving...";

            var body = new URLSearchParams();
            body.set("exercise_id", String(exerciseId));
            body.set("sentences", JSON.stringify(sentences));
            body.set("distractors", JSON.stringify(distractors));

            fetch("?url=acad/exerciseSentenceOrder", { method: "POST", body: body })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    status.textContent = data.message || (data.success ? "Saved." : "Error.");
                })
                .catch(function () { status.textContent = "Network error."; });
        });
    }

    /**
     * "Dialogue": lista de turnos (rol + línea) más un generador de voces
     * que sintetiza TODOS los turnos de una vez con una voz por rol (para
     * sonar a dos hablantes distintos). A diferencia de FILL_BLANKS/
     * SENTENCE_ORDER, aquí este editor reemplaza también al gestor genérico
     * de audio de referencia (sections.audio queda vacío para este tipo,
     * ver refresh()) porque el audio de un diálogo SIEMPRE se genera en
     * bloque, emparejado turno a turno — agregar clips sueltos ahí rompería
     * ese emparejamiento por `orden`.
     */
    function renderDialogueEditor(container, exerciseId) {
        var voices = [
            ["en-US-JennyNeural", "Jenny (female)"],
            ["en-US-AriaNeural", "Aria (female)"],
            ["en-US-MichelleNeural", "Michelle (female)"],
            ["en-US-AnaNeural", "Ana (female, child-like)"],
            ["en-US-GuyNeural", "Guy (male)"],
            ["en-US-AndrewNeural", "Andrew (male)"],
            ["en-US-BrianNeural", "Brian (male)"],
            ["en-US-ChristopherNeural", "Christopher (male)"],
            ["en-US-EricNeural", "Eric (male)"],
            ["en-US-RogerNeural", "Roger (male)"],
            ["en-US-SteffanNeural", "Steffan (male)"],
        ];

        function voiceOptions(selected) {
            return voices.map(function (v) {
                return '<option value="' + v[0] + '"' + (v[0] === selected ? " selected" : "") + '>' + escapeHtml(v[1]) + "</option>";
            }).join("");
        }

        container.innerHTML =
            "<h3>Dialogue turns</h3>" +
            '<p class="crud-hint">Each turn is one line said by Speaker A or Speaker B, in order.</p>' +
            "<div id=\"acadDialogueList\"></div>" +
            "<button type=\"button\" id=\"acadTurnAdd\" class=\"sgd-doc-btn\">＋ Add turn</button> " +
            "<button type=\"button\" id=\"acadDialogueSave\" class=\"sgd-doc-btn sgd-doc-btn-primary\">Save turns</button> " +
            "<span id=\"acadDialogueSaveStatus\"></span>" +
            '<div style="margin-top:16px;padding-top:10px;border-top:1px dashed #444;">' +
            "<h4>Generate voices</h4>" +
            '<p class="crud-hint">Save the turns first, then pick a voice for each speaker. This regenerates ALL turn audio at once.</p>' +
            'Speaker A voice: <select id="acadDlgVoice1">' + voiceOptions("en-US-JennyNeural") + "</select><br>" +
            'Speaker B voice: <select id="acadDlgVoice2">' + voiceOptions("en-US-GuyNeural") + "</select><br>" +
            '<button type="button" id="acadDlgGenerateVoices" class="sgd-doc-btn sgd-doc-btn-primary" style="margin-top:8px;">🔊 Generate voices for all turns</button> ' +
            '<span id="acadDlgVoiceStatus"></span>' +
            "</div>";

        var list = qs("#acadDialogueList", container);

        function addRow(texto, role) {
            var row = document.createElement("div");
            row.className = "acad-turn-row";
            row.style.margin = "6px 0";
            row.innerHTML =
                '<select class="acad-turn-role">' +
                '<option value="1"' + (role === 2 ? "" : " selected") + ">Speaker A</option>" +
                '<option value="2"' + (role === 2 ? " selected" : "") + ">Speaker B</option>" +
                "</select> " +
                '<input type="text" class="acad-turn-text form-input" style="width:55%" placeholder="Line for this turn" value="">' +
                ' <button type="button" class="acad-turn-remove sgd-doc-btn sgd-doc-btn-danger">✕</button>';
            row.querySelector(".acad-turn-text").value = texto || "";
            row.querySelector(".acad-turn-remove").addEventListener("click", function () { row.remove(); });
            list.appendChild(row);
        }

        fetch("?url=acad/exerciseDialogueTurns&exercise_id=" + exerciseId)
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data.success && Array.isArray(data.turns) && data.turns.length) {
                    data.turns.forEach(function (t) { addRow(t.texto_en, t.role); });
                } else {
                    addRow("", 1);
                    addRow("", 2);
                }
            })
            .catch(function () { addRow("", 1); addRow("", 2); });

        qs("#acadTurnAdd", container).addEventListener("click", function () { addRow("", 1); });

        qs("#acadDialogueSave", container).addEventListener("click", function () {
            var turns = [];
            list.querySelectorAll(".acad-turn-row").forEach(function (row) {
                turns.push({
                    texto_en: row.querySelector(".acad-turn-text").value,
                    role: parseInt(row.querySelector(".acad-turn-role").value, 10),
                });
            });

            var status = qs("#acadDialogueSaveStatus", container);
            status.textContent = "Saving...";

            var body = new URLSearchParams();
            body.set("exercise_id", String(exerciseId));
            body.set("turns", JSON.stringify(turns));

            fetch("?url=acad/exerciseDialogueTurns", { method: "POST", body: body })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    status.textContent = data.message || (data.success ? "Saved." : "Error.");
                })
                .catch(function () { status.textContent = "Network error."; });
        });

        qs("#acadDlgGenerateVoices", container).addEventListener("click", function () {
            var status = qs("#acadDlgVoiceStatus", container);
            var btn = qs("#acadDlgGenerateVoices", container);
            status.textContent = "Generating voices for all turns… this can take a bit.";
            btn.disabled = true;

            var body = new URLSearchParams();
            body.set("exercise_id", String(exerciseId));
            body.set("generate_dialogue", "1");
            body.set("voice_role1", qs("#acadDlgVoice1", container).value);
            body.set("voice_role2", qs("#acadDlgVoice2", container).value);

            fetch("?url=acad/exerciseReferenceAudio", { method: "POST", body: body })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    status.textContent = data.message || (data.success ? "Generated." : "Error.");
                    btn.disabled = false;
                })
                .catch(function () {
                    status.textContent = "Network error.";
                    btn.disabled = false;
                });
        });
    }

    /**
     * "True/False (with correction)": lista de enunciados, cada uno con su
     * texto y si es verdadero o falso tal como está escrito. A diferencia de
     * FILL_BLANKS/SENTENCE_ORDER no hay señuelos ni cobertura que validar —
     * cada fila es autosuficiente.
     */
    function renderTrueFalseEditor(container, exerciseId) {
        container.innerHTML =
            "<h3>Statements (True/False)</h3>" +
            '<p class="crud-hint">Write each statement and mark whether it\'s true or false as written. The reading text/context goes in the Prompt field above.</p>' +
            "<div id=\"acadTfList\"></div>" +
            "<button type=\"button\" id=\"acadTfAdd\" class=\"sgd-doc-btn\">＋ Add statement</button> " +
            "<button type=\"button\" id=\"acadTfSave\" class=\"sgd-doc-btn sgd-doc-btn-primary\">Save statements</button> " +
            "<span id=\"acadTfSaveStatus\"></span>";

        var list = qs("#acadTfList", container);

        function addRow(texto, isTrue) {
            var row = document.createElement("div");
            row.className = "acad-tf-row";
            row.style.margin = "6px 0";
            row.innerHTML =
                '<select class="acad-tf-row-value">' +
                '<option value="1"' + (isTrue === false ? "" : " selected") + '>True</option>' +
                '<option value="0"' + (isTrue === false ? " selected" : "") + '>False</option>' +
                '</select> ' +
                '<input type="text" class="acad-tf-row-text form-input" style="width:60%" placeholder="Statement text" value="">' +
                ' <button type="button" class="acad-tf-row-remove sgd-doc-btn sgd-doc-btn-danger">✕</button>';
            row.querySelector(".acad-tf-row-text").value = texto || "";
            row.querySelector(".acad-tf-row-remove").addEventListener("click", function () { row.remove(); });
            list.appendChild(row);
        }

        fetch("?url=acad/exerciseTrueFalseStatements&exercise_id=" + exerciseId)
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data.success && Array.isArray(data.statements) && data.statements.length) {
                    data.statements.forEach(function (s) { addRow(s.texto_en, s.is_true); });
                } else {
                    addRow("", true);
                    addRow("", false);
                }
            })
            .catch(function () { addRow("", true); addRow("", false); });

        qs("#acadTfAdd", container).addEventListener("click", function () { addRow("", true); });

        qs("#acadTfSave", container).addEventListener("click", function () {
            var statements = [];
            list.querySelectorAll(".acad-tf-row").forEach(function (row) {
                statements.push({
                    texto_en: row.querySelector(".acad-tf-row-text").value,
                    is_true: row.querySelector(".acad-tf-row-value").value === "1",
                });
            });

            var status = qs("#acadTfSaveStatus", container);
            status.textContent = "Saving...";

            var body = new URLSearchParams();
            body.set("exercise_id", String(exerciseId));
            body.set("statements", JSON.stringify(statements));

            fetch("?url=acad/exerciseTrueFalseStatements", { method: "POST", body: body })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    status.textContent = data.message || (data.success ? "Saved." : "Error.");
                })
                .catch(function () { status.textContent = "Network error."; });
        });
    }

    /**
     * "Categorize": lista de categorías (etiquetas de texto libre) + lista
     * de items, cada item con un <select> que apunta a una de esas
     * categorías por posición (1-indexado, igual que el rol de DIALOGUE).
     * Si se borra una categoría, los <select> de items se reconstruyen para
     * reflejar la lista nueva (y los que apuntaban a una categoría que ya
     * no existe quedan sin elegir, para que el admin los corrija a mano).
     */
    function renderCategorizeEditor(container, exerciseId) {
        container.innerHTML =
            "<h3>Categories</h3>" +
            '<p class="crud-hint">Add at least 2 categories, then assign each item to one of them. Every category needs at least one item.</p>' +
            "<div id=\"acadCatCategoryList\"></div>" +
            "<button type=\"button\" id=\"acadCatCategoryAdd\" class=\"sgd-doc-btn\">＋ Add category</button>" +
            "<h3 style=\"margin-top:16px;\">Items</h3>" +
            "<div id=\"acadCatItemList\"></div>" +
            "<button type=\"button\" id=\"acadCatItemAdd\" class=\"sgd-doc-btn\">＋ Add item</button> " +
            "<button type=\"button\" id=\"acadCatSave\" class=\"sgd-doc-btn sgd-doc-btn-primary\">Save</button> " +
            "<span id=\"acadCatSaveStatus\"></span>";

        var categoryList = qs("#acadCatCategoryList", container);
        var itemList = qs("#acadCatItemList", container);

        function categoryLabels() {
            return Array.prototype.map.call(categoryList.querySelectorAll(".acad-cat-category-text"), function (inp) {
                return inp.value;
            });
        }

        function refreshItemSelectOptions() {
            var labels = categoryLabels();
            itemList.querySelectorAll(".acad-cat-item-row").forEach(function (row) {
                var select = row.querySelector(".acad-cat-item-category");
                var current = select.value;
                select.innerHTML = "";
                labels.forEach(function (label, i) {
                    var opt = document.createElement("option");
                    opt.value = String(i + 1);
                    opt.textContent = label || "(category " + (i + 1) + ")";
                    select.appendChild(opt);
                });
                if (current && Number(current) <= labels.length) select.value = current;
            });
        }

        function addCategoryRow(label) {
            var row = document.createElement("div");
            row.className = "acad-cat-category-row";
            row.style.margin = "6px 0";
            row.innerHTML =
                '<input type="text" class="acad-cat-category-text form-input" style="width:40%" placeholder="Category label, e.g. Food">' +
                ' <button type="button" class="acad-cat-category-remove sgd-doc-btn sgd-doc-btn-danger">✕</button>';
            row.querySelector(".acad-cat-category-text").value = label || "";
            row.querySelector(".acad-cat-category-text").addEventListener("input", refreshItemSelectOptions);
            row.querySelector(".acad-cat-category-remove").addEventListener("click", function () {
                row.remove();
                refreshItemSelectOptions();
            });
            categoryList.appendChild(row);
        }

        function addItemRow(texto, categoryIndex) {
            var row = document.createElement("div");
            row.className = "acad-cat-item-row";
            row.style.margin = "6px 0";
            row.innerHTML =
                '<input type="text" class="acad-cat-item-text form-input" style="width:40%" placeholder="Item text, e.g. apple">' +
                ' <select class="acad-cat-item-category"></select>' +
                ' <button type="button" class="acad-cat-item-remove sgd-doc-btn sgd-doc-btn-danger">✕</button>';
            row.querySelector(".acad-cat-item-text").value = texto || "";
            row.querySelector(".acad-cat-item-remove").addEventListener("click", function () { row.remove(); });
            itemList.appendChild(row);
            refreshItemSelectOptions();
            if (categoryIndex) row.querySelector(".acad-cat-item-category").value = String(categoryIndex);
        }

        fetch("?url=acad/exerciseCategorize&exercise_id=" + exerciseId)
            .then(function (r) { return r.json(); })
            .then(function (data) {
                var categories = (data.success && Array.isArray(data.categories) && data.categories.length) ? data.categories : ["", ""];
                categories.forEach(function (c) { addCategoryRow(c); });
                var items = (data.success && Array.isArray(data.items)) ? data.items : [];
                if (items.length) {
                    items.forEach(function (it) { addItemRow(it.texto_en, it.category_index); });
                } else {
                    addItemRow("", 1);
                    addItemRow("", 2);
                }
            })
            .catch(function () {
                addCategoryRow(""); addCategoryRow("");
                addItemRow("", 1); addItemRow("", 2);
            });

        qs("#acadCatCategoryAdd", container).addEventListener("click", function () { addCategoryRow(""); });
        qs("#acadCatItemAdd", container).addEventListener("click", function () { addItemRow("", 1); });

        qs("#acadCatSave", container).addEventListener("click", function () {
            var categories = categoryLabels();
            var items = [];
            itemList.querySelectorAll(".acad-cat-item-row").forEach(function (row) {
                items.push({
                    texto_en: row.querySelector(".acad-cat-item-text").value,
                    category_index: Number(row.querySelector(".acad-cat-item-category").value || 0),
                });
            });

            var status = qs("#acadCatSaveStatus", container);
            status.textContent = "Saving...";

            var body = new URLSearchParams();
            body.set("exercise_id", String(exerciseId));
            body.set("categories", JSON.stringify(categories));
            body.set("items", JSON.stringify(items));

            fetch("?url=acad/exerciseCategorize", { method: "POST", body: body })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    status.textContent = data.message || (data.success ? "Saved." : "Error.");
                })
                .catch(function () { status.textContent = "Network error."; });
        });
    }

    /**
     * "Spelling": lista de palabras a deletrear, cada una con un audio TTS
     * propio (emparejado por orden, igual que los turnos de DIALOGUE). El
     * audio se regenera EN BLOQUE con un solo botón después de guardar las
     * palabras — como con DIALOGUE, el panel genérico de audio suelto no
     * aplica aquí (refresh() lo oculta para este tipo).
     */
    function renderSpellingEditor(container, exerciseId) {
        container.innerHTML =
            "<h3>Words to spell</h3>" +
            '<p class="crud-hint">Add each word, save, then generate the audio below. The word text is never shown to the student — only heard.</p>' +
            "<div id=\"acadSpellList\"></div>" +
            "<button type=\"button\" id=\"acadSpellAdd\" class=\"sgd-doc-btn\">＋ Add word</button> " +
            "<button type=\"button\" id=\"acadSpellSave\" class=\"sgd-doc-btn sgd-doc-btn-primary\">Save words</button> " +
            "<span id=\"acadSpellSaveStatus\"></span>" +
            '<div style="margin-top:16px;padding-top:10px;border-top:1px dashed #444;">' +
            "<h4>Generate audio</h4>" +
            '<p class="crud-hint">Save the words first. This regenerates ALL word audio at once, in the order above.</p>' +
            '<button type="button" id="acadSpellGenerateAudio" class="sgd-doc-btn sgd-doc-btn-primary">🔊 Generate audio for all words</button> ' +
            '<span id="acadSpellAudioStatus"></span>' +
            "</div>";

        var list = qs("#acadSpellList", container);

        function addRow(texto) {
            var row = document.createElement("div");
            row.className = "acad-spell-row";
            row.style.margin = "6px 0";
            row.innerHTML =
                '<input type="text" class="acad-spell-row-text form-input" style="width:40%" placeholder="Word, e.g. necessary" value="">' +
                ' <button type="button" class="acad-spell-row-remove sgd-doc-btn sgd-doc-btn-danger">✕</button>';
            row.querySelector(".acad-spell-row-text").value = texto || "";
            row.querySelector(".acad-spell-row-remove").addEventListener("click", function () { row.remove(); });
            list.appendChild(row);
        }

        fetch("?url=acad/exerciseSpellingWords&exercise_id=" + exerciseId)
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data.success && Array.isArray(data.words) && data.words.length) {
                    data.words.forEach(function (w) { addRow(w.texto_en); });
                } else {
                    addRow(""); addRow("");
                }
            })
            .catch(function () { addRow(""); addRow(""); });

        qs("#acadSpellAdd", container).addEventListener("click", function () { addRow(""); });

        qs("#acadSpellSave", container).addEventListener("click", function () {
            var words = [];
            list.querySelectorAll(".acad-spell-row").forEach(function (row) {
                words.push(row.querySelector(".acad-spell-row-text").value);
            });

            var status = qs("#acadSpellSaveStatus", container);
            status.textContent = "Saving...";

            var body = new URLSearchParams();
            body.set("exercise_id", String(exerciseId));
            body.set("words", JSON.stringify(words));

            fetch("?url=acad/exerciseSpellingWords", { method: "POST", body: body })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    status.textContent = data.message || (data.success ? "Saved." : "Error.");
                })
                .catch(function () { status.textContent = "Network error."; });
        });

        qs("#acadSpellGenerateAudio", container).addEventListener("click", function () {
            var status = qs("#acadSpellAudioStatus", container);
            var btn = qs("#acadSpellGenerateAudio", container);
            status.textContent = "Generating audio for all words… this can take a bit.";
            btn.disabled = true;

            var body = new URLSearchParams();
            body.set("exercise_id", String(exerciseId));
            body.set("generate_spelling", "1");

            fetch("?url=acad/exerciseReferenceAudio", { method: "POST", body: body })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    status.textContent = data.message || (data.success ? "Generated." : "Error.");
                    btn.disabled = false;
                })
                .catch(function () {
                    status.textContent = "Network error.";
                    btn.disabled = false;
                });
        });
    }

    /**
     * "Clock": lista de horas a identificar, cada una con la frase que se
     * sintetiza por TTS ("It's four fifteen.") + hora (1-12) + minuto
     * (0-59) correctos. Mismo patrón de generación de audio en bloque que
     * renderSpellingEditor() — refresh() también oculta el panel genérico
     * de audio suelto para este tipo.
     */
    function renderClockEditor(container, exerciseId) {
        container.innerHTML =
            "<h3>Times to identify</h3>" +
            '<p class="crud-hint">For each time, write the phrase to speak (e.g. "It\'s four fifteen.") and the correct hour/minute. Save, then generate the audio below.</p>' +
            "<div id=\"acadClockList\"></div>" +
            "<button type=\"button\" id=\"acadClockAdd\" class=\"sgd-doc-btn\">＋ Add time</button> " +
            "<button type=\"button\" id=\"acadClockSave\" class=\"sgd-doc-btn sgd-doc-btn-primary\">Save times</button> " +
            "<span id=\"acadClockSaveStatus\"></span>" +
            '<div style="margin-top:16px;padding-top:10px;border-top:1px dashed #444;">' +
            "<h4>Generate audio</h4>" +
            '<p class="crud-hint">Save the times first. This regenerates ALL audio at once, in the order above.</p>' +
            '<button type="button" id="acadClockGenerateAudio" class="sgd-doc-btn sgd-doc-btn-primary">🔊 Generate audio for all times</button> ' +
            '<span id="acadClockAudioStatus"></span>' +
            "</div>";

        var list = qs("#acadClockList", container);

        function addRow(texto, hour, minute) {
            var row = document.createElement("div");
            row.className = "acad-clock-row";
            row.style.margin = "6px 0";
            row.innerHTML =
                '<input type="text" class="acad-clock-row-text form-input" style="width:35%" placeholder="Phrase to speak, e.g. It\'s four fifteen." value="">' +
                ' <input type="number" class="acad-clock-row-hour form-input" style="width:60px" min="1" max="12" placeholder="hour">' +
                ' : <input type="number" class="acad-clock-row-minute form-input" style="width:60px" min="0" max="59" placeholder="min">' +
                ' <button type="button" class="acad-clock-row-remove sgd-doc-btn sgd-doc-btn-danger">✕</button>';
            row.querySelector(".acad-clock-row-text").value = texto || "";
            row.querySelector(".acad-clock-row-hour").value = hour || "";
            row.querySelector(".acad-clock-row-minute").value = (minute === undefined || minute === null) ? "" : minute;
            row.querySelector(".acad-clock-row-remove").addEventListener("click", function () { row.remove(); });
            list.appendChild(row);
        }

        fetch("?url=acad/exerciseClockItems&exercise_id=" + exerciseId)
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data.success && Array.isArray(data.items) && data.items.length) {
                    data.items.forEach(function (it) { addRow(it.texto_en, it.hour, it.minute); });
                } else {
                    addRow("", "", ""); addRow("", "", "");
                }
            })
            .catch(function () { addRow("", "", ""); addRow("", "", ""); });

        qs("#acadClockAdd", container).addEventListener("click", function () { addRow("", "", ""); });

        qs("#acadClockSave", container).addEventListener("click", function () {
            var items = [];
            list.querySelectorAll(".acad-clock-row").forEach(function (row) {
                items.push({
                    texto_en: row.querySelector(".acad-clock-row-text").value,
                    hour: Number(row.querySelector(".acad-clock-row-hour").value || 0),
                    minute: Number(row.querySelector(".acad-clock-row-minute").value || 0),
                });
            });

            var status = qs("#acadClockSaveStatus", container);
            status.textContent = "Saving...";

            var body = new URLSearchParams();
            body.set("exercise_id", String(exerciseId));
            body.set("items", JSON.stringify(items));

            fetch("?url=acad/exerciseClockItems", { method: "POST", body: body })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    status.textContent = data.message || (data.success ? "Saved." : "Error.");
                })
                .catch(function () { status.textContent = "Network error."; });
        });

        qs("#acadClockGenerateAudio", container).addEventListener("click", function () {
            var status = qs("#acadClockAudioStatus", container);
            var btn = qs("#acadClockGenerateAudio", container);
            status.textContent = "Generating audio for all times… this can take a bit.";
            btn.disabled = true;

            var body = new URLSearchParams();
            body.set("exercise_id", String(exerciseId));
            body.set("generate_clock", "1");

            fetch("?url=acad/exerciseReferenceAudio", { method: "POST", body: body })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    status.textContent = data.message || (data.success ? "Generated." : "Error.");
                    btn.disabled = false;
                })
                .catch(function () {
                    status.textContent = "Network error.";
                    btn.disabled = false;
                });
        });
    }

    /**
     * "Number drill": lista de números a identificar, cada uno con la frase
     * en palabras que se sintetiza por TTS ("two hundred and fifty-three.")
     * + el número correcto en dígitos. Mismo patrón de generación de audio
     * en bloque que renderClockEditor()/renderSpellingEditor().
     */
    function renderNumberDrillEditor(container, exerciseId) {
        container.innerHTML =
            "<h3>Numbers to identify</h3>" +
            '<p class="crud-hint">For each number, write the phrase to speak (e.g. "two hundred and fifty-three.") and the correct number in digits. Save, then generate the audio below.</p>' +
            "<div id=\"acadNumDrillList\"></div>" +
            "<button type=\"button\" id=\"acadNumDrillAdd\" class=\"sgd-doc-btn\">＋ Add number</button> " +
            "<button type=\"button\" id=\"acadNumDrillSave\" class=\"sgd-doc-btn sgd-doc-btn-primary\">Save numbers</button> " +
            "<span id=\"acadNumDrillSaveStatus\"></span>" +
            '<div style="margin-top:16px;padding-top:10px;border-top:1px dashed #444;">' +
            "<h4>Generate audio</h4>" +
            '<p class="crud-hint">Save the numbers first. This regenerates ALL audio at once, in the order above.</p>' +
            '<button type="button" id="acadNumDrillGenerateAudio" class="sgd-doc-btn sgd-doc-btn-primary">🔊 Generate audio for all numbers</button> ' +
            '<span id="acadNumDrillAudioStatus"></span>' +
            "</div>";

        var list = qs("#acadNumDrillList", container);

        function addRow(texto, number) {
            var row = document.createElement("div");
            row.className = "acad-numdrill-row";
            row.style.margin = "6px 0";
            row.innerHTML =
                '<input type="text" class="acad-numdrill-row-text form-input" style="width:45%" placeholder="Phrase to speak, e.g. two hundred and fifty-three." value="">' +
                ' <input type="number" class="acad-numdrill-row-number form-input" style="width:90px" min="0" max="65535" placeholder="number">' +
                ' <button type="button" class="acad-numdrill-row-remove sgd-doc-btn sgd-doc-btn-danger">✕</button>';
            row.querySelector(".acad-numdrill-row-text").value = texto || "";
            row.querySelector(".acad-numdrill-row-number").value = (number === undefined || number === null) ? "" : number;
            row.querySelector(".acad-numdrill-row-remove").addEventListener("click", function () { row.remove(); });
            list.appendChild(row);
        }

        fetch("?url=acad/exerciseNumberDrillItems&exercise_id=" + exerciseId)
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data.success && Array.isArray(data.items) && data.items.length) {
                    data.items.forEach(function (it) { addRow(it.texto_en, it.number); });
                } else {
                    addRow("", ""); addRow("", "");
                }
            })
            .catch(function () { addRow("", ""); addRow("", ""); });

        qs("#acadNumDrillAdd", container).addEventListener("click", function () { addRow("", ""); });

        qs("#acadNumDrillSave", container).addEventListener("click", function () {
            var items = [];
            list.querySelectorAll(".acad-numdrill-row").forEach(function (row) {
                items.push({
                    texto_en: row.querySelector(".acad-numdrill-row-text").value,
                    number: Number(row.querySelector(".acad-numdrill-row-number").value || 0),
                });
            });

            var status = qs("#acadNumDrillSaveStatus", container);
            status.textContent = "Saving...";

            var body = new URLSearchParams();
            body.set("exercise_id", String(exerciseId));
            body.set("items", JSON.stringify(items));

            fetch("?url=acad/exerciseNumberDrillItems", { method: "POST", body: body })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    status.textContent = data.message || (data.success ? "Saved." : "Error.");
                })
                .catch(function () { status.textContent = "Network error."; });
        });

        qs("#acadNumDrillGenerateAudio", container).addEventListener("click", function () {
            var status = qs("#acadNumDrillAudioStatus", container);
            var btn = qs("#acadNumDrillGenerateAudio", container);
            status.textContent = "Generating audio for all numbers… this can take a bit.";
            btn.disabled = true;

            var body = new URLSearchParams();
            body.set("exercise_id", String(exerciseId));
            body.set("generate_number_drill", "1");

            fetch("?url=acad/exerciseReferenceAudio", { method: "POST", body: body })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    status.textContent = data.message || (data.success ? "Generated." : "Error.");
                    btn.disabled = false;
                })
                .catch(function () {
                    status.textContent = "Network error.";
                    btn.disabled = false;
                });
        });
    }

    /**
     * Lista de N audios de referencia del ejercicio, cada uno con reproductor
     * y botón de borrar, más un panel para agregar uno nuevo (grabado en el
     * navegador con MediaRecorder, igual que el widget del estudiante, o
     * subido como archivo).
     */
    function renderReferenceAudioManager(container, exerciseId) {
        container.innerHTML =
            '<h3 id="acadRefAudioTitle">Reference audio</h3>' +
            '<div id="acadRefAudioList"></div>' +
            '<div style="margin-top:10px;">' +
            '<input type="text" id="acadRefAudioLabel" class="form-input" style="width:220px" placeholder="Label (optional, e.g. Good morning)"> ' +
            '<button type="button" id="acadRefAudioRecord" class="sgd-doc-btn">🎙️ Record</button> ' +
            '<button type="button" id="acadRefAudioStop" class="sgd-doc-btn" disabled>⏹ Stop</button> ' +
            '<input type="file" id="acadRefAudioFile" accept="audio/*">' +
            '<br><audio id="acadRefAudioPreview" controls style="margin-top:8px;display:none;"></audio>' +
            '<br><button type="button" id="acadRefAudioAdd" class="sgd-doc-btn sgd-doc-btn-primary" disabled>＋ Add reference audio</button> ' +
            '<span id="acadRefAudioStatus"></span>' +
            '</div>' +
            '<div style="margin-top:14px;padding-top:10px;border-top:1px dashed #444;">' +
            '<span class="crud-hint">Or generate with an AI voice (no recording needed):</span><br>' +
            '<input type="text" id="acadRefAudioTtsText" class="form-input" style="width:60%;margin-top:6px;" placeholder="Text to speak, e.g. Good morning."> ' +
            '<input type="text" id="acadRefAudioTtsLabel" class="form-input" style="width:220px;margin-top:6px;" placeholder="Label (optional — blank to hide, e.g. for Sentence order)"> ' +
            '<button type="button" id="acadRefAudioTtsGenerate" class="sgd-doc-btn sgd-doc-btn-primary">🔊 Generate voice</button> ' +
            '<span id="acadRefAudioTtsStatus"></span>' +
            '</div>' +
            '<div style="margin-top:14px;padding-top:10px;border-top:1px dashed #444;">' +
            '<span class="crud-hint">Or reuse an audio already loaded for another exercise:</span><br>' +
            '<input type="text" id="acadRefAudioLibSearch" class="form-input" style="width:60%;margin-top:6px;" placeholder="Search by exercise/lesson/unit title or label…"> ' +
            '<button type="button" id="acadRefAudioLibSearchBtn" class="sgd-doc-btn">🔎 Search library</button>' +
            '<div id="acadRefAudioLibResults" style="margin-top:8px;"></div>' +
            '</div>';

        var titleEl = qs("#acadRefAudioTitle", container);
        var list = qs("#acadRefAudioList", container);
        var labelInput = qs("#acadRefAudioLabel", container);
        var recordBtn = qs("#acadRefAudioRecord", container);
        var stopBtn = qs("#acadRefAudioStop", container);
        var fileInput = qs("#acadRefAudioFile", container);
        var preview = qs("#acadRefAudioPreview", container);
        var addBtn = qs("#acadRefAudioAdd", container);
        var status = qs("#acadRefAudioStatus", container);
        var ttsText = qs("#acadRefAudioTtsText", container);
        var ttsLabel = qs("#acadRefAudioTtsLabel", container);
        var ttsBtn = qs("#acadRefAudioTtsGenerate", container);
        var ttsStatus = qs("#acadRefAudioTtsStatus", container);

        var mediaRecorder = null;
        var chunks = [];
        var chosenBlob = null;

        function loadList() {
            fetch("?url=acad/exerciseReferenceAudio&exercise_id=" + exerciseId)
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (!data.success) {
                        titleEl.textContent = "Reference audio";
                        list.innerHTML = '<p class="crud-hint" style="color:#c0392b">' + escapeHtml(data.message || "Could not load reference audio.") + '</p>';
                        return;
                    }
                    var audios = Array.isArray(data.audios) ? data.audios : [];
                    titleEl.textContent = "Reference audio (" + audios.length + ")";
                    list.innerHTML = audios.length ? "" : '<p class="crud-hint">No reference audio yet.</p>';
                    audios.forEach(function (a) {
                        var row = document.createElement("div");
                        row.style.margin = "6px 0";
                        row.innerHTML =
                            (a.texto_en ? "<strong>" + escapeHtml(a.texto_en) + "</strong> " : "") +
                            '<audio controls src="' + escapeHtml(a.ruta) + '"></audio> ' +
                            '<button type="button" class="sgd-doc-btn sgd-doc-btn-danger acad-refaudio-remove">✕ Delete</button>';
                        row.querySelector(".acad-refaudio-remove").addEventListener("click", function () {
                            var body = new URLSearchParams();
                            body.set("exercise_id", String(exerciseId));
                            body.set("delete_id", String(a.id));
                            fetch("?url=acad/exerciseReferenceAudio", { method: "POST", body: body })
                                .then(function (r) { return r.json(); })
                                .then(function () { loadList(); });
                        });
                        list.appendChild(row);
                    });
                })
                .catch(function () {
                    titleEl.textContent = "Reference audio";
                    list.innerHTML = '<p class="crud-hint" style="color:#c0392b">Network error loading reference audio.</p>';
                });
        }

        function showTake(blob) {
            chosenBlob = blob;
            preview.src = URL.createObjectURL(blob);
            preview.style.display = "block";
            addBtn.disabled = false;
        }

        if (navigator.mediaDevices && window.MediaRecorder) {
            recordBtn.addEventListener("click", function () {
                navigator.mediaDevices.getUserMedia({ audio: true }).then(function (stream) {
                    chunks = [];
                    mediaRecorder = new MediaRecorder(stream);
                    mediaRecorder.ondataavailable = function (e) { if (e.data.size > 0) chunks.push(e.data); };
                    mediaRecorder.onstop = function () {
                        recordBtn.classList.remove("sgd-doc-btn-danger");
                        showTake(new Blob(chunks, { type: mediaRecorder.mimeType || "audio/webm" }));
                        stream.getTracks().forEach(function (t) { t.stop(); });
                    };
                    mediaRecorder.start();
                    recordBtn.disabled = true;
                    recordBtn.classList.add("sgd-doc-btn-danger");
                    stopBtn.disabled = false;
                    status.textContent = "Recording...";
                }).catch(function () {
                    status.textContent = "Microphone access denied. Use the file picker instead.";
                });
            });

            stopBtn.addEventListener("click", function () {
                if (mediaRecorder && mediaRecorder.state !== "inactive") mediaRecorder.stop();
                recordBtn.disabled = false;
                stopBtn.disabled = true;
                status.textContent = "Recording ready.";
            });
        } else {
            recordBtn.disabled = true;
            stopBtn.disabled = true;
        }

        fileInput.addEventListener("change", function () {
            if (fileInput.files && fileInput.files[0]) showTake(fileInput.files[0]);
        });

        addBtn.addEventListener("click", function () {
            if (!chosenBlob) {
                status.textContent = "Record or choose an audio file first.";
                return;
            }
            var ext = extensionForMime(chosenBlob.type);
            var body = new FormData();
            body.set("exercise_id", String(exerciseId));
            body.set("texto_en", labelInput.value || "");
            body.set("archivo", chosenBlob, "reference." + ext);

            status.textContent = "Uploading...";
            addBtn.disabled = true;

            fetch("?url=acad/exerciseReferenceAudio", { method: "POST", body: body })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    status.textContent = data.message || (data.success ? "Added." : "Error.");
                    if (data.success) {
                        labelInput.value = "";
                        fileInput.value = "";
                        preview.removeAttribute("src");
                        preview.style.display = "none";
                        chosenBlob = null;
                        loadList();
                    } else {
                        addBtn.disabled = false;
                    }
                })
                .catch(function () {
                    status.textContent = "Network error.";
                    addBtn.disabled = false;
                });
        });

        ttsBtn.addEventListener("click", function () {
            var text = (ttsText.value || "").trim();
            if (!text) {
                ttsStatus.textContent = "Type the text to speak first.";
                return;
            }
            var body = new URLSearchParams();
            body.set("exercise_id", String(exerciseId));
            body.set("generate_text", text);
            body.set("generate_label", (ttsLabel.value || "").trim());

            ttsStatus.textContent = "Generating voice…";
            ttsBtn.disabled = true;

            fetch("?url=acad/exerciseReferenceAudio", { method: "POST", body: body })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    ttsStatus.textContent = data.message || (data.success ? "Generated." : "Error.");
                    ttsBtn.disabled = false;
                    if (data.success) {
                        ttsText.value = "";
                        ttsLabel.value = "";
                        loadList();
                    }
                })
                .catch(function () {
                    ttsStatus.textContent = "Network error.";
                    ttsBtn.disabled = false;
                });
        });

        var libSearchInput = qs("#acadRefAudioLibSearch", container);
        var libSearchBtn = qs("#acadRefAudioLibSearchBtn", container);
        var libResults = qs("#acadRefAudioLibResults", container);

        function searchLibrary() {
            var q = (libSearchInput.value || "").trim();
            libResults.innerHTML = '<p class="crud-hint">Searching…</p>';
            fetch("?url=acad/audioLibrary&q=" + encodeURIComponent(q))
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (!data.success) {
                        libResults.innerHTML = '<p class="crud-hint" style="color:#c0392b">' + escapeHtml(data.message || "Could not search the audio library.") + '</p>';
                        return;
                    }
                    var audios = Array.isArray(data.audios) ? data.audios : [];
                    if (!audios.length) {
                        libResults.innerHTML = '<p class="crud-hint">No matching audio found.</p>';
                        return;
                    }
                    libResults.innerHTML = "";
                    audios.forEach(function (a) {
                        var row = document.createElement("div");
                        row.style.margin = "8px 0";
                        row.style.paddingBottom = "6px";
                        row.style.borderBottom = "1px solid #333";
                        var context = escapeHtml(a.unit_titulo_en || "") + " › " + escapeHtml(a.lesson_titulo_en || "") + " › " + escapeHtml(a.exercise_titulo_en || "");
                        row.innerHTML =
                            '<div class="crud-hint">' + context + '</div>' +
                            (a.texto_en ? "<strong>" + escapeHtml(a.texto_en) + "</strong> " : "") +
                            '<audio controls src="' + escapeHtml(a.ruta) + '"></audio> ';
                        if (String(a.exercise_id) === String(exerciseId)) {
                            row.innerHTML += '<span class="crud-hint">(already linked here)</span>';
                        } else {
                            var linkBtn = document.createElement("button");
                            linkBtn.type = "button";
                            linkBtn.className = "sgd-doc-btn sgd-doc-btn-primary";
                            linkBtn.textContent = "↪ Link to this exercise";
                            linkBtn.addEventListener("click", function () {
                                linkBtn.disabled = true;
                                var body = new URLSearchParams();
                                body.set("source_audio_id", String(a.id));
                                body.set("target_exercise_id", String(exerciseId));
                                fetch("?url=acad/audioLibrary", { method: "POST", body: body })
                                    .then(function (r) { return r.json(); })
                                    .then(function (linkData) {
                                        if (linkData.success) {
                                            loadList();
                                            linkBtn.textContent = "Linked ✓";
                                        } else {
                                            linkBtn.disabled = false;
                                            linkBtn.textContent = linkData.message || "Error";
                                        }
                                    })
                                    .catch(function () {
                                        linkBtn.disabled = false;
                                        linkBtn.textContent = "Network error";
                                    });
                            });
                            row.appendChild(linkBtn);
                        }
                        libResults.appendChild(row);
                    });
                })
                .catch(function () {
                    libResults.innerHTML = '<p class="crud-hint" style="color:#c0392b">Network error searching the audio library.</p>';
                });
        }

        libSearchBtn.addEventListener("click", searchLibrary);
        libSearchInput.addEventListener("keydown", function (ev) {
            if (ev.key === "Enter") {
                ev.preventDefault();
                searchLibrary();
            }
        });

        loadList();
    }

    /**
     * El motor CRUD genérico pinta un botón "Configurar" en el toolbar por
     * tener esa acción concedida sobre acad_exercise (la necesitamos para
     * autorizar los endpoints de audio/opciones), pero ese botón nunca tuvo
     * una acción propia asignada (accion_codigo vacío) — crud.js le dispara
     * un alert() de "sin handler" al hacer clic. Lo reusamos para lo que su
     * propio nombre indica: mostrar/ocultar este panel de configuración.
     * Se intercepta en fase de captura para que nuestro handler corra ANTES
     * que el de crud.js (el orden de fases del DOM lo garantiza sin importar
     * el orden de carga de los scripts) y se detiene la propagación para que
     * el alert() genérico nunca llegue a dispararse.
     */
    function wireConfigurarButton(form, panel) {
        // Delegado en el form (no en el botón directamente) por si el motor
        // CRUD llega a reconstruir el toolbar al seleccionar una fila.
        form.addEventListener("click", function (ev) {
            var btn = ev.target.closest('.btn-accion[data-accion=""]');
            if (!btn) return;
            ev.preventDefault();
            ev.stopImmediatePropagation();
            panel.style.display = panel.style.display === "none" ? "" : "none";
        }, true);
    }

    function refresh(form) {
        var panel = ensurePanel(form);
        var exerciseId = currentExerciseId();

        if (!exerciseId) {
            renderNote(panel, "Save the exercise first to configure reference audio or options.");
            return;
        }

        var sections = ensureSections(panel);
        var typeCode = currentExerciseTypeCode();

        if (typeCode === "DIALOGUE" || typeCode === "SPELLING" || typeCode === "CLOCK" || typeCode === "NUMBER_DRILL") {
            // El audio de un diálogo/spelling se genera en bloque (emparejado
            // por orden) desde el propio editor de turnos/palabras — el
            // gestor genérico de audio suelto no aplica aquí.
            sections.audio.innerHTML = "";
        } else {
            renderReferenceAudioManager(sections.audio, exerciseId);
        }

        if (typeCode === "MULTIPLE_CHOICE") {
            renderOptionsEditor(sections.options, exerciseId);
        } else if (typeCode === "FILL_BLANKS") {
            renderWordBankEditor(sections.options, exerciseId, form);
        } else if (typeCode === "SENTENCE_ORDER") {
            renderSentenceOrderEditor(sections.options, exerciseId);
        } else if (typeCode === "DIALOGUE") {
            renderDialogueEditor(sections.options, exerciseId);
        } else if (typeCode === "TRUE_FALSE_FIX") {
            renderTrueFalseEditor(sections.options, exerciseId);
        } else if (typeCode === "CATEGORIZE") {
            renderCategorizeEditor(sections.options, exerciseId);
        } else if (typeCode === "SPELLING") {
            renderSpellingEditor(sections.options, exerciseId);
        } else if (typeCode === "CLOCK") {
            renderClockEditor(sections.options, exerciseId);
        } else if (typeCode === "NUMBER_DRILL") {
            renderNumberDrillEditor(sections.options, exerciseId);
        } else {
            sections.options.innerHTML = "";
        }
    }

    document.addEventListener("DOMContentLoaded", function () {
        var form = qs('form[data-crud-context="acad_exercise"]');
        if (!form) return;

        var panel = ensurePanel(form);
        wireConfigurarButton(form, panel);
        refresh(form);

        var typeSelect = qs('[name="exercise_type_id"]', form);
        if (typeSelect) {
            typeSelect.addEventListener("change", function () { refresh(form); });
        }

        document.addEventListener("click", function (ev) {
            if (ev.target.closest(".crud-row")) {
                setTimeout(function () { refresh(form); }, 80);
            }
        });
    });
})();
