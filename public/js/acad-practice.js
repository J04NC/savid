(function () {
    "use strict";

    var panel = document.getElementById("acadPracticePanel");
    if (!panel) return;

    var exerciseId = panel.getAttribute("data-exercise-id");
    var statusEl = document.getElementById("acadPracticeStatus");

    function setStatus(text) {
        if (statusEl) statusEl.textContent = text;
    }

    /**
     * Safari (iOS/macOS) no soporta WebM: cuando graba con MediaRecorder sin
     * pedir un mimeType explícito, produce audio/mp4 (AAC), no audio/webm
     * como Chrome/Android. Si se etiqueta ese blob como "audio/webm" a la
     * fuerza (como se hacía antes), el <audio> de vista previa no puede
     * decodificarlo y muestra "Error" — hay que usar el mimeType real que
     * MediaRecorder reporta. El servidor ya acepta audio/mp4 (whitelist en
     * AcadAudioValidationService), así que solo hacía falta dejar de mentir
     * sobre el tipo en el navegador.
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

    function submitForm(body) {
        setStatus("Submitting...");
        return fetch("?url=acad/practice", { method: "POST", body: body })
            .then(function (r) { return r.json(); })
            .then(function (data) {
                if (data.success) {
                    var msg = data.message || "Submitted.";
                    if (typeof data.correct === "boolean") {
                        msg += data.correct
                            ? " Score: " + data.score + "/" + data.max_score
                            : " Score: " + data.score + "/" + data.max_score;
                    }
                    setStatus(msg);
                } else {
                    setStatus(data.message || "Error submitting answer.");
                }
                return data;
            })
            .catch(function () {
                setStatus("Network error.");
            });
    }

    var readingForm = document.getElementById("acadReadingForm");
    if (readingForm) {
        readingForm.addEventListener("submit", function (ev) {
            ev.preventDefault();
            var selected = readingForm.querySelector('input[name="selected_option_id"]:checked');
            if (!selected) {
                setStatus("Select an option first.");
                return;
            }
            var body = new URLSearchParams();
            body.set("exercise_id", exerciseId);
            body.set("selected_option_id", selected.value);
            submitForm(body);
        });
    }

    var writingForm = document.getElementById("acadWritingForm");
    if (writingForm) {
        writingForm.addEventListener("submit", function (ev) {
            ev.preventDefault();
            var text = writingForm.querySelector('[name="respuesta_texto"]').value;
            var body = new URLSearchParams();
            body.set("exercise_id", exerciseId);
            body.set("respuesta_texto", text);
            submitForm(body);
        });
    }

    // Un ejercicio AUDIO_RESPONSE puede tener N audios de referencia, cada uno
    // con su propio ciclo grabar/escuchar/borrar/re-grabar/confirmar. Cada
    // ".acad-audio-slot" se inicializa por separado con su propio estado
    // (closure), para que grabar en un slot no afecte a los demás.
    document.querySelectorAll(".acad-audio-slot").forEach(initAudioSlot);

    initFillBlanks();
    initSentenceOrder();
    document.querySelectorAll(".acad-tt-slot").forEach(initTongueTwisterSlot);
    initTongueTwisterReferenceDurations();
    initDialogue();
    initTrueFalseFix();
    initCategorize();
    initSpelling();
    initClock();
    initNumberDrill();

    function initAudioSlot(slotEl) {
        var referenceAudioId = slotEl.getAttribute("data-reference-audio-id");
        var recordBtn = slotEl.querySelector(".acad-slot-record");
        var stopBtn = slotEl.querySelector(".acad-slot-stop");
        var preview = slotEl.querySelector(".acad-slot-preview");
        var deleteBtn = slotEl.querySelector(".acad-slot-delete");
        var confirmBtn = slotEl.querySelector(".acad-slot-confirm");
        var statusEl = slotEl.querySelector(".acad-slot-status");
        if (!recordBtn || !confirmBtn) return;

        var mediaRecorder = null;
        var chunks = [];
        var chosenBlob = null;

        function slotStatus(text) {
            if (statusEl) statusEl.textContent = text;
        }

        function showTake(blob, mime) {
            chosenBlob = { blob: blob, mime: mime || "audio/webm" };
            preview.src = URL.createObjectURL(blob);
            preview.style.display = "block";
            deleteBtn.style.display = "inline-block";
            confirmBtn.disabled = false;
            recordBtn.disabled = true;
        }

        function resetTake() {
            chosenBlob = null;
            preview.removeAttribute("src");
            preview.style.display = "none";
            deleteBtn.style.display = "none";
            confirmBtn.disabled = true;
            recordBtn.disabled = false;
            recordBtn.classList.remove("sgd-doc-btn-danger");
        }

        if (navigator.mediaDevices && window.MediaRecorder) {
            recordBtn.addEventListener("click", function () {
                navigator.mediaDevices.getUserMedia({ audio: true }).then(function (stream) {
                    chunks = [];
                    mediaRecorder = new MediaRecorder(stream);
                    mediaRecorder.ondataavailable = function (e) { if (e.data.size > 0) chunks.push(e.data); };
                    mediaRecorder.onstop = function () {
                        recordBtn.classList.remove("sgd-doc-btn-danger");
                        var actualMime = mediaRecorder.mimeType || "audio/webm";
                        var blob = new Blob(chunks, { type: actualMime });
                        showTake(blob, actualMime);
                        stream.getTracks().forEach(function (t) { t.stop(); });
                    };
                    mediaRecorder.start();
                    recordBtn.disabled = true;
                    recordBtn.classList.add("sgd-doc-btn-danger");
                    stopBtn.disabled = false;
                    slotStatus("Recording...");
                }).catch(function () {
                    slotStatus("Microphone access denied. Please allow microphone access to record.");
                });
            });

            stopBtn.addEventListener("click", function () {
                if (mediaRecorder && mediaRecorder.state !== "inactive") {
                    mediaRecorder.stop();
                }
                stopBtn.disabled = true;
                slotStatus("Recording ready. Listen, then delete to retry or confirm to submit.");
            });
        } else {
            recordBtn.disabled = true;
            stopBtn.disabled = true;
            slotStatus("Recording is not supported in this browser.");
        }

        deleteBtn.addEventListener("click", function () {
            resetTake();
            slotStatus("Recording deleted. Record again when ready.");
        });

        confirmBtn.addEventListener("click", function () {
            if (!chosenBlob) {
                slotStatus("Record or choose an audio file first.");
                return;
            }
            var ext = extensionForMime(chosenBlob.mime);
            var body = new FormData();
            body.set("exercise_id", exerciseId);
            body.set("reference_audio_id", referenceAudioId);
            body.set("archivo", chosenBlob.blob, "recording." + ext);

            confirmBtn.disabled = true;
            slotStatus("Submitting...");
            fetch("?url=acad/practice", { method: "POST", body: body })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (data.success) {
                        slotStatus("Confirmed — submitted for grading.");
                        recordBtn.disabled = true;
                        deleteBtn.disabled = true;
                    } else {
                        slotStatus(data.message || "Error submitting recording.");
                        confirmBtn.disabled = false;
                    }
                })
                .catch(function () {
                    slotStatus("Network error.");
                    confirmBtn.disabled = false;
                });
        });
    }

    /**
     * "Fill in the blanks": toca una palabra de la bolsa para seleccionarla,
     * luego toca el hueco donde va (se descartó arrastre real porque no es
     * confiable en celular). Tocar un hueco ya lleno lo deshace y devuelve la
     * palabra a la bolsa. Todo en memoria hasta que se pulsa "Submit answer".
     */
    function initFillBlanks() {
        var blanks = document.querySelectorAll(".acad-blank");
        var chips = document.querySelectorAll(".acad-word-chip");
        var submitBtn = document.getElementById("acadFillBlanksSubmit");
        var fbStatus = document.getElementById("acadFillBlanksStatus");
        if (!blanks.length || !submitBtn) return;

        var selectedChip = null;
        var submitted = false;

        function fbSetStatus(text) {
            if (fbStatus) fbStatus.textContent = text;
        }

        function selectChip(chip) {
            if (selectedChip) selectedChip.classList.remove("acad-word-chip-selected");
            if (selectedChip === chip) {
                selectedChip = null;
                return;
            }
            selectedChip = chip;
            chip.classList.add("acad-word-chip-selected");
        }

        chips.forEach(function (chip) {
            chip.addEventListener("click", function () {
                if (submitted || chip.classList.contains("acad-word-chip-used")) return;
                selectChip(chip);
            });
        });

        blanks.forEach(function (blank) {
            blank.addEventListener("click", function () {
                if (submitted) return;

                var occupantId = blank.getAttribute("data-occupant-chip-id");
                if (occupantId) {
                    var occupant = document.querySelector('.acad-word-chip[data-option-id="' + occupantId + '"]');
                    if (occupant) occupant.classList.remove("acad-word-chip-used");
                    blank.removeAttribute("data-occupant-chip-id");
                    blank.removeAttribute("data-word");
                    blank.textContent = "";
                    blank.classList.remove("acad-blank-filled");
                    return;
                }

                if (!selectedChip) {
                    fbSetStatus("Select a word first, then tap a blank.");
                    return;
                }

                var word = selectedChip.textContent;
                blank.textContent = word;
                blank.setAttribute("data-word", word);
                blank.setAttribute("data-occupant-chip-id", selectedChip.getAttribute("data-option-id"));
                blank.classList.add("acad-blank-filled");
                selectedChip.classList.add("acad-word-chip-used");
                selectedChip.classList.remove("acad-word-chip-selected");
                selectedChip = null;
                fbSetStatus("");
            });
        });

        submitBtn.addEventListener("click", function () {
            var answers = {};
            blanks.forEach(function (blank) {
                var word = blank.getAttribute("data-word");
                if (word) answers[blank.getAttribute("data-blank-index")] = word;
            });

            var body = new URLSearchParams();
            body.set("exercise_id", exerciseId);
            body.set("blanks", JSON.stringify(answers));

            fbSetStatus("Submitting...");
            submitBtn.disabled = true;

            fetch("?url=acad/practice", { method: "POST", body: body })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (data.success) {
                        submitted = true;
                        fbSetStatus(data.message + " (" + data.score + "/" + data.max_score + ")");
                    } else {
                        fbSetStatus(data.message || "Error submitting answer.");
                        submitBtn.disabled = false;
                    }
                })
                .catch(function () {
                    fbSetStatus("Network error.");
                    submitBtn.disabled = false;
                });
        });
    }

    /**
     * "Sentence order": misma mecanica de toca-palabra / toca-hueco que
     * initFillBlanks(), pero los huecos ("slots") estan agrupados por
     * oracion (una palabra suelta puede tocar cualquier slot de cualquier
     * oracion; solo se penaliza al calificar si quedo en la oracion o
     * posicion equivocada). El envio manda, por oracion, la secuencia de
     * ids de opcion colocados en orden de slot.
     */
    function initSentenceOrder() {
        var rows = document.querySelectorAll(".acad-order-row");
        var chips = document.querySelectorAll(".acad-wordbank .acad-word-chip");
        var submitBtn = document.getElementById("acadSentenceOrderSubmit");
        var soStatus = document.getElementById("acadSentenceOrderStatus");
        if (!rows.length || !submitBtn) return;

        var selectedChip = null;
        var submitted = false;

        function soSetStatus(text) {
            if (soStatus) soStatus.textContent = text;
        }

        function selectChip(chip) {
            if (selectedChip) selectedChip.classList.remove("acad-word-chip-selected");
            if (selectedChip === chip) {
                selectedChip = null;
                return;
            }
            selectedChip = chip;
            chip.classList.add("acad-word-chip-selected");
        }

        chips.forEach(function (chip) {
            chip.addEventListener("click", function () {
                if (submitted || chip.classList.contains("acad-word-chip-used")) return;
                selectChip(chip);
            });
        });

        document.querySelectorAll(".acad-order-slot").forEach(function (slot) {
            slot.addEventListener("click", function () {
                if (submitted) return;

                var occupantId = slot.getAttribute("data-filled-option-id");
                if (occupantId) {
                    var occupant = document.querySelector('.acad-word-chip[data-option-id="' + occupantId + '"]');
                    if (occupant) occupant.classList.remove("acad-word-chip-used");
                    slot.removeAttribute("data-filled-option-id");
                    slot.textContent = "";
                    slot.classList.remove("acad-order-slot-filled");
                    return;
                }

                if (!selectedChip) {
                    soSetStatus("Select a word first, then tap a slot.");
                    return;
                }

                slot.textContent = selectedChip.textContent;
                slot.setAttribute("data-filled-option-id", selectedChip.getAttribute("data-option-id"));
                slot.classList.add("acad-order-slot-filled");
                selectedChip.classList.add("acad-word-chip-used");
                selectedChip.classList.remove("acad-word-chip-selected");
                selectedChip = null;
                soSetStatus("");
            });
        });

        submitBtn.addEventListener("click", function () {
            var answers = {};
            rows.forEach(function (row) {
                var sentenceIndex = row.getAttribute("data-sentence-index");
                var ids = [];
                row.querySelectorAll(".acad-order-slot").forEach(function (slot) {
                    var id = slot.getAttribute("data-filled-option-id");
                    if (id) ids.push(parseInt(id, 10));
                });
                answers[sentenceIndex] = ids;
            });

            var body = new URLSearchParams();
            body.set("exercise_id", exerciseId);
            body.set("order_answers", JSON.stringify(answers));

            soSetStatus("Submitting...");
            submitBtn.disabled = true;

            fetch("?url=acad/practice", { method: "POST", body: body })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (data.success) {
                        submitted = true;
                        soSetStatus(data.message + " (" + data.score + "/" + data.max_score + ")");
                    } else {
                        soSetStatus(data.message || "Error submitting answer.");
                        submitBtn.disabled = false;
                    }
                })
                .catch(function () {
                    soSetStatus("Network error.");
                    submitBtn.disabled = false;
                });
        });
    }

    /**
     * Lee la duración (en segundos) de cada audio de referencia de un
     * ejercicio TONGUE_TWISTER directamente del navegador (metadata nativa
     * de <audio>, sin ffmpeg/ffprobe en el servidor) y la muestra como meta
     * de referencia junto al reproductor.
     */
    function initTongueTwisterReferenceDurations() {
        document.querySelectorAll(".acad-tt-reference-audio").forEach(function (audioEl) {
            var target = audioEl.parentElement ? audioEl.parentElement.querySelector(".acad-tt-reference-duration") : null;
            if (!target) return;
            function show() {
                if (audioEl.duration && isFinite(audioEl.duration)) {
                    target.textContent = audioEl.duration.toFixed(1) + "s";
                }
            }
            if (audioEl.readyState >= 1) show();
            audioEl.addEventListener("loadedmetadata", show);
        });
    }

    /**
     * Trabalenguas cronometrado: mismo ciclo de grabar/escuchar/descartar
     * que initAudioSlot(), pero SIN bloqueo tras confirmar — el estudiante
     * puede grabar tantas tomas como quiera para ver su progresión de
     * velocidad. La duración se mide con Date.now() alrededor de
     * start()/stop() del MediaRecorder (nada de análisis de audio en
     * servidor) y se manda junto con la grabación; al confirmar se recarga
     * la página para que el historial (ya renderizado en servidor) muestre
     * la nueva toma — así no hay que duplicar en JS el formato de la lista.
     */
    function initTongueTwisterSlot(slotEl) {
        var recordBtn = slotEl.querySelector(".acad-tt-record");
        var stopBtn = slotEl.querySelector(".acad-tt-stop");
        var preview = slotEl.querySelector(".acad-tt-preview");
        var deleteBtn = slotEl.querySelector(".acad-tt-delete");
        var confirmBtn = slotEl.querySelector(".acad-tt-confirm");
        var statusEl = slotEl.querySelector(".acad-tt-status");
        var referenceAudioId = slotEl.getAttribute("data-reference-audio-id");
        if (!recordBtn || !confirmBtn) return;

        var mediaRecorder = null;
        var chunks = [];
        var chosenBlob = null;
        var recordStartedAt = 0;
        var durationMs = 0;

        function ttStatus(text) {
            if (statusEl) statusEl.textContent = text;
        }

        function showTake(blob) {
            chosenBlob = blob;
            preview.src = URL.createObjectURL(blob);
            preview.style.display = "block";
            deleteBtn.style.display = "inline-block";
            confirmBtn.disabled = false;
            recordBtn.disabled = true;
        }

        function resetTake() {
            chosenBlob = null;
            preview.removeAttribute("src");
            preview.style.display = "none";
            deleteBtn.style.display = "none";
            confirmBtn.disabled = true;
            recordBtn.disabled = false;
            recordBtn.classList.remove("sgd-doc-btn-danger");
        }

        if (navigator.mediaDevices && window.MediaRecorder) {
            recordBtn.addEventListener("click", function () {
                navigator.mediaDevices.getUserMedia({ audio: true }).then(function (stream) {
                    chunks = [];
                    mediaRecorder = new MediaRecorder(stream);
                    mediaRecorder.ondataavailable = function (e) { if (e.data.size > 0) chunks.push(e.data); };
                    mediaRecorder.onstop = function () {
                        recordBtn.classList.remove("sgd-doc-btn-danger");
                        durationMs = Date.now() - recordStartedAt;
                        showTake(new Blob(chunks, { type: mediaRecorder.mimeType || "audio/webm" }));
                        stream.getTracks().forEach(function (t) { t.stop(); });
                    };
                    recordStartedAt = Date.now();
                    mediaRecorder.start();
                    recordBtn.disabled = true;
                    recordBtn.classList.add("sgd-doc-btn-danger");
                    stopBtn.disabled = false;
                    ttStatus("Recording...");
                }).catch(function () {
                    ttStatus("Microphone access denied. Please allow microphone access to record.");
                });
            });

            stopBtn.addEventListener("click", function () {
                if (mediaRecorder && mediaRecorder.state !== "inactive") {
                    mediaRecorder.stop();
                }
                stopBtn.disabled = true;
                ttStatus("Got it — listen back, then discard to retry or save to keep this attempt.");
            });
        } else {
            recordBtn.disabled = true;
            stopBtn.disabled = true;
            ttStatus("Recording is not supported in this browser.");
        }

        deleteBtn.addEventListener("click", function () {
            resetTake();
            ttStatus("Discarded. Record again when ready.");
        });

        confirmBtn.addEventListener("click", function () {
            if (!chosenBlob) {
                ttStatus("Record an attempt first.");
                return;
            }
            var body = new FormData();
            body.set("exercise_id", exerciseId);
            body.set("reference_audio_id", referenceAudioId);
            body.set("duration_ms", String(durationMs));
            body.set("archivo", chosenBlob, "recording." + extensionForMime(chosenBlob.type));

            confirmBtn.disabled = true;
            ttStatus("Saving...");
            fetch("?url=acad/practice", { method: "POST", body: body })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (data.success) {
                        ttStatus("Saved! Reloading to show it in your attempt history...");
                        location.reload();
                    } else {
                        ttStatus(data.message || "Error saving attempt.");
                        confirmBtn.disabled = false;
                    }
                })
                .catch(function () {
                    ttStatus("Network error.");
                    confirmBtn.disabled = false;
                });
        });
    }

    /**
     * Diálogo (role-play): controla el modo de revelado de texto (completo /
     * solo iniciales / oculto — las 3 pasadas que pide el libro) y arma la
     * reproducción encadenada de la conversación completa (audio TTS para
     * los turnos del otro rol, tu propia grabación confirmada para los
     * tuyos). El widget de grabación en sí no necesita código nuevo: cada
     * turno tuyo se renderiza como un ".acad-audio-slot" normal, que
     * initAudioSlot() ya inicializa más arriba en este mismo archivo.
     */
    function initDialogue() {
        var revealBtns = document.querySelectorAll(".acad-dlg-reveal-btn");
        var lines = document.querySelectorAll(".acad-dlg-line");
        if (!revealBtns.length) return;

        function applyMode(mode) {
            lines.forEach(function (p) {
                var full = p.getAttribute("data-full") || "";
                if (mode === "initials") {
                    p.textContent = full.replace(/[A-Za-z]+/g, function (w) {
                        return w.charAt(0) + "_".repeat(w.length - 1);
                    });
                    p.classList.remove("acad-dlg-line-hidden");
                } else if (mode === "none") {
                    p.textContent = "";
                    p.classList.add("acad-dlg-line-hidden");
                } else {
                    p.textContent = full;
                    p.classList.remove("acad-dlg-line-hidden");
                }
            });
            revealBtns.forEach(function (b) {
                b.classList.toggle("sgd-doc-btn-primary", b.getAttribute("data-mode") === mode);
            });
        }

        revealBtns.forEach(function (btn) {
            btn.addEventListener("click", function () { applyMode(btn.getAttribute("data-mode")); });
        });

        var playAllBtn = document.getElementById("acadDialoguePlayAll");
        var dlgStatus = document.getElementById("acadDialogueStatus");
        if (!playAllBtn) return;

        function dlgSetStatus(text) {
            if (dlgStatus) dlgStatus.textContent = text;
        }

        playAllBtn.addEventListener("click", function () {
            var clips = [];
            document.querySelectorAll(".acad-dlg-turn").forEach(function (turn) {
                var mine = turn.querySelector(".acad-dlg-my-recording");
                var reference = turn.querySelector(".acad-dlg-audio");
                var src = mine ? mine.getAttribute("src") : (reference ? reference.getAttribute("src") : null);
                if (src) clips.push(src);
            });
            if (!clips.length) {
                dlgSetStatus("No audio available yet.");
                return;
            }

            var player = new Audio();
            var i = 0;
            player.onended = playNext;
            player.onerror = function () { dlgSetStatus("Could not play turn " + i + "."); };

            function playNext() {
                if (i >= clips.length) {
                    dlgSetStatus("Done.");
                    return;
                }
                i++;
                dlgSetStatus("Playing turn " + i + " of " + clips.length + "...");
                player.src = clips[i - 1];
                player.play();
            }

            playNext();
        });
    }

    /**
     * "True/False (with correction)": tocar True/False marca la respuesta de
     * ese enunciado (resaltado); al marcar False aparece un textarea para
     * escribir la corrección (se oculta y se limpia si vuelve a marcar
     * True). Se autocalifica la parte V/F al instante; las correcciones de
     * los marcados como False quedan para que el profesor las revise — el
     * backend decide eso, aquí solo se manda lo que el estudiante marcó.
     */
    function initTrueFalseFix() {
        var statements = document.querySelectorAll(".acad-tf-statement");
        var submitBtn = document.getElementById("acadTrueFalseSubmit");
        var tfStatus = document.getElementById("acadTrueFalseStatus");
        if (!statements.length || !submitBtn) return;

        function tfSetStatus(text) {
            if (tfStatus) tfStatus.textContent = text;
        }

        statements.forEach(function (stmtEl) {
            var btns = stmtEl.querySelectorAll(".acad-tf-btn");
            var correction = stmtEl.querySelector(".acad-tf-correction");

            btns.forEach(function (btn) {
                btn.addEventListener("click", function () {
                    btns.forEach(function (b) { b.classList.remove("sgd-doc-btn-primary"); });
                    btn.classList.add("sgd-doc-btn-primary");
                    stmtEl.setAttribute("data-answer", btn.getAttribute("data-value"));

                    if (btn.getAttribute("data-value") === "false") {
                        correction.style.display = "block";
                    } else {
                        correction.style.display = "none";
                        correction.value = "";
                    }
                });
            });
        });

        submitBtn.addEventListener("click", function () {
            var answers = {};
            var missing = 0;
            statements.forEach(function (stmtEl) {
                var answer = stmtEl.getAttribute("data-answer");
                if (!answer) {
                    missing++;
                    return;
                }
                var optionId = stmtEl.getAttribute("data-option-id");
                var correction = stmtEl.querySelector(".acad-tf-correction");
                answers[optionId] = { answer: answer, correction: answer === "false" ? correction.value : "" };
            });

            if (missing > 0) {
                tfSetStatus("Mark True or False for every statement first.");
                return;
            }

            var body = new URLSearchParams();
            body.set("exercise_id", exerciseId);
            body.set("answers", JSON.stringify(answers));

            tfSetStatus("Submitting...");
            submitBtn.disabled = true;

            fetch("?url=acad/practice", { method: "POST", body: body })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (data.success) {
                        tfSetStatus(data.message + " (" + data.score + "/" + data.max_score + ")");
                    } else {
                        tfSetStatus(data.message || "Error submitting answer.");
                        submitBtn.disabled = false;
                    }
                })
                .catch(function () {
                    tfSetStatus("Network error.");
                    submitBtn.disabled = false;
                });
        });
    }

    function initCategorize() {
        var items = document.querySelectorAll(".acad-cat-item");
        var submitBtn = document.getElementById("acadCategorizeSubmit");
        var catStatus = document.getElementById("acadCategorizeStatus");
        if (!items.length || !submitBtn) return;

        function catSetStatus(text) {
            if (catStatus) catStatus.textContent = text;
        }

        submitBtn.addEventListener("click", function () {
            var answers = {};
            var missing = 0;
            items.forEach(function (itemEl) {
                var select = itemEl.querySelector(".acad-cat-select");
                var value = select ? select.value : "";
                if (!value) {
                    missing++;
                    return;
                }
                answers[itemEl.getAttribute("data-option-id")] = parseInt(value, 10);
            });

            if (missing > 0) {
                catSetStatus("Choose a category for every item first.");
                return;
            }

            var body = new URLSearchParams();
            body.set("exercise_id", exerciseId);
            body.set("answers", JSON.stringify(answers));

            catSetStatus("Submitting...");
            submitBtn.disabled = true;

            fetch("?url=acad/practice", { method: "POST", body: body })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (data.success) {
                        catSetStatus(data.message + " (" + data.score + "/" + data.max_score + ")");
                    } else {
                        catSetStatus(data.message || "Error submitting answer.");
                        submitBtn.disabled = false;
                    }
                })
                .catch(function () {
                    catSetStatus("Network error.");
                    submitBtn.disabled = false;
                });
        });
    }

    function initSpelling() {
        var items = document.querySelectorAll(".acad-spell-item");
        var submitBtn = document.getElementById("acadSpellingSubmit");
        var spellStatus = document.getElementById("acadSpellingStatus");
        if (!items.length || !submitBtn) return;

        function spellSetStatus(text) {
            if (spellStatus) spellStatus.textContent = text;
        }

        submitBtn.addEventListener("click", function () {
            var answers = {};
            var missing = 0;
            items.forEach(function (itemEl) {
                var input = itemEl.querySelector(".acad-spell-input");
                var value = (input ? input.value : "").trim();
                if (!value) {
                    missing++;
                    return;
                }
                answers[itemEl.getAttribute("data-option-id")] = value;
            });

            if (missing > 0) {
                spellSetStatus("Type an answer for every word first.");
                return;
            }

            var body = new URLSearchParams();
            body.set("exercise_id", exerciseId);
            body.set("answers", JSON.stringify(answers));

            spellSetStatus("Submitting...");
            submitBtn.disabled = true;

            fetch("?url=acad/practice", { method: "POST", body: body })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (data.success) {
                        spellSetStatus(data.message + " (" + data.score + "/" + data.max_score + ")");
                    } else {
                        spellSetStatus(data.message || "Error submitting answer.");
                        submitBtn.disabled = false;
                    }
                })
                .catch(function () {
                    spellSetStatus("Network error.");
                    submitBtn.disabled = false;
                });
        });
    }

    function initClock() {
        var items = document.querySelectorAll(".acad-clock-item");
        var submitBtn = document.getElementById("acadClockSubmit");
        var clockStatus = document.getElementById("acadClockStatus");
        if (!items.length || !submitBtn) return;

        function clockSetStatus(text) {
            if (clockStatus) clockStatus.textContent = text;
        }

        submitBtn.addEventListener("click", function () {
            var answers = {};
            var missing = 0;
            items.forEach(function (itemEl) {
                var input = itemEl.querySelector(".acad-clock-input");
                var value = (input ? input.value : "").trim();
                if (!value) {
                    missing++;
                    return;
                }
                answers[itemEl.getAttribute("data-option-id")] = value;
            });

            if (missing > 0) {
                clockSetStatus("Write a time for every item first.");
                return;
            }

            var body = new URLSearchParams();
            body.set("exercise_id", exerciseId);
            body.set("answers", JSON.stringify(answers));

            clockSetStatus("Submitting...");
            submitBtn.disabled = true;

            fetch("?url=acad/practice", { method: "POST", body: body })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (data.success) {
                        clockSetStatus(data.message + " (" + data.score + "/" + data.max_score + ")");
                    } else {
                        clockSetStatus(data.message || "Error submitting answer.");
                        submitBtn.disabled = false;
                    }
                })
                .catch(function () {
                    clockSetStatus("Network error.");
                    submitBtn.disabled = false;
                });
        });
    }

    function initNumberDrill() {
        var items = document.querySelectorAll(".acad-numdrill-item");
        var submitBtn = document.getElementById("acadNumberDrillSubmit");
        var numStatus = document.getElementById("acadNumberDrillStatus");
        if (!items.length || !submitBtn) return;

        function numSetStatus(text) {
            if (numStatus) numStatus.textContent = text;
        }

        submitBtn.addEventListener("click", function () {
            var answers = {};
            var missing = 0;
            items.forEach(function (itemEl) {
                var input = itemEl.querySelector(".acad-numdrill-input");
                var value = (input ? input.value : "").trim();
                if (!value) {
                    missing++;
                    return;
                }
                answers[itemEl.getAttribute("data-option-id")] = value;
            });

            if (missing > 0) {
                numSetStatus("Write a number for every item first.");
                return;
            }

            var body = new URLSearchParams();
            body.set("exercise_id", exerciseId);
            body.set("answers", JSON.stringify(answers));

            numSetStatus("Submitting...");
            submitBtn.disabled = true;

            fetch("?url=acad/practice", { method: "POST", body: body })
                .then(function (r) { return r.json(); })
                .then(function (data) {
                    if (data.success) {
                        numSetStatus(data.message + " (" + data.score + "/" + data.max_score + ")");
                    } else {
                        numSetStatus(data.message || "Error submitting answer.");
                        submitBtn.disabled = false;
                    }
                })
                .catch(function () {
                    numSetStatus("Network error.");
                    submitBtn.disabled = false;
                });
        });
    }
})();
