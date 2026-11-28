<?php
/**
 * Router Principal con Middleware de Seguridad
 */
class Router
{
    public function run()
    {
        $url = $_GET['url'] ?? 'login';
        $url = trim($url, '/');
        $parts = explode('/', $url);

        $controllerName = ucfirst($parts[0]) . 'Controller';
        $method = $parts[1] ?? 'index';
        $params = array_slice($parts, 2);

        // 🔥 MIDDLEWARE DE SEGURIDAD
        $this->middleware($controllerName, $method);

        if (SessionManager::userLogged()
            && ContextGateService::mustRedirectToContextSelection($controllerName, $method)) {
            // Un fetch() sigue la redirección y recibe HTML donde esperaba JSON:
            // queda constancia para poder distinguirlo de otros fallos.
            if ($_SERVER['REQUEST_METHOD'] === 'POST') {
                @file_put_contents(
                    BASE_PATH . '/storage/debug_permisos_http.log',
                    sprintf(
                        "[%s] REDIRIGIDO a contexto | url=%s | %s::%s\n",
                        date('Y-m-d H:i:s'),
                        (string)($_GET['url'] ?? ''),
                        $controllerName,
                        $method
                    ),
                    FILE_APPEND
                );
            }

            header('Location: ?url=context/cambiarSede');
            exit;
        }

        $controllerFile = BASE_PATH . '/app/controllers/' . $controllerName . '.php';

        if (!file_exists($controllerFile)) {
            $controllerName = 'ModuleController';
            $controllerFile = BASE_PATH . '/app/controllers/ModuleController.php';
        }

        require_once $controllerFile;
        $controller = new $controllerName();

        if (!method_exists($controller, $method)) {
            http_response_code(404);
            error_log("404: método no encontrado $controllerName::$method() | url=" . (string)($_GET['url'] ?? ''));
            $this->render404();
            exit;
        }

        call_user_func_array([$controller, $method], $params);
    }

    /**
     * Página 404 genérica (app/views/error_404.php): nunca debe revelar el
     * nombre de la clase/método interno que se buscó — eso solo queda en
     * error_log(), no en la respuesta al cliente.
     */
    private function render404(): void
    {
        $error404VolverUrl = (class_exists('SessionManager') && SessionManager::userLogged())
            ? '?url=dashboard'
            : '?url=login';
        $error404VolverTexto = (class_exists('SessionManager') && SessionManager::userLogged())
            ? 'Volver al inicio'
            : 'Volver al inicio de sesión';

        require BASE_PATH . '/app/views/error_404.php';
    }

    /**
     * Deja rastro de accesos denegados por falta de PERMISO (no por falta de
     * sesión — eso solo redirige a login y ocurre todo el tiempo por sesiones
     * expiradas, sin valor como señal). Varias entradas seguidas del mismo
     * usuario/IP contra rutas distintas es señal de reconocimiento o intento
     * de escalar privilegios, y hoy no quedaba rastro de esto en ningún lado.
     */
    private static function logAccesoDenegado(string $razon): void
    {
        $linea = sprintf(
            "[%s] url=%s ip=%s usuario_id=%s razon=%s\n",
            date('Y-m-d H:i:s'),
            (string)($_GET['url'] ?? ''),
            (string)($_SERVER['REMOTE_ADDR'] ?? ''),
            (string)($_SESSION['user_id'] ?? 'ninguno'),
            $razon
        );

        @file_put_contents(BASE_PATH . '/storage/acceso_denegado.log', $linea, FILE_APPEND);
    }

    /**
     * Deja rastro de por qué falló el CSRF: distingue "no había sesión" de
     * "el token del navegador no coincide con el de la sesión" (página servida
     * desde caché con un token viejo). Solo huellas cortas, nunca el token.
     */
    private static function logFalloCsrf(): void
    {
        $enviado = $_POST['csrf_token'] ?? ($_SERVER['HTTP_X_CSRF_TOKEN'] ?? null);
        $enSesion = $_SESSION['csrf_token'] ?? null;

        $huella = static function ($v): string {
            return is_string($v) && $v !== '' ? substr(hash('sha256', $v), 0, 8) : 'ninguno';
        };

        $linea = sprintf(
            "[%s] url=%s sesion_id=%s hay_sesion=%s token_sesion=%s token_enviado=%s via=%s login=%s\n",
            date('Y-m-d H:i:s'),
            (string)($_GET['url'] ?? ''),
            $huella(session_id()),
            $_SESSION === [] ? 'no(vacia)' : 'si',
            $huella($enSesion),
            $huella($enviado),
            isset($_POST['csrf_token']) ? 'form' : (isset($_SERVER['HTTP_X_CSRF_TOKEN']) ? 'header' : 'nada'),
            isset($_SESSION['user_id']) ? 'si' : 'no'
        );

        @file_put_contents(BASE_PATH . '/storage/debug_csrf.log', $linea, FILE_APPEND);
    }

    /**
     * ¿El cliente espera JSON? (fetch/XHR de la app: cuerpo JSON, Accept JSON
     * o X-Requested-With). Se usa para no responderle HTML/texto plano.
     */
    private static function requestWantsJson(): bool
    {
        $contentType = strtolower((string)($_SERVER['CONTENT_TYPE'] ?? ''));
        if (strpos($contentType, 'application/json') !== false) {
            return true;
        }

        $accept = strtolower((string)($_SERVER['HTTP_ACCEPT'] ?? ''));
        if (strpos($accept, 'application/json') !== false) {
            return true;
        }

        return strtolower((string)($_SERVER['HTTP_X_REQUESTED_WITH'] ?? '')) === 'xmlhttprequest';
    }

    private function middleware($controllerName, $method)
    {
        /*
         * CSRF: toda request POST (formularios nativos vía $_POST['csrf_token'], fetch/XHR
         * vía header X-CSRF-Token inyectado por public/js/csrf.js) debe traer el token de
         * la sesión actual. Corre antes que cualquier otra verificación porque $_SESSION ya
         * está activo desde public/index.php para cualquier visitante, incluso sin login.
         */
        if ($_SERVER['REQUEST_METHOD'] === 'POST' && class_exists('CsrfService') && !CsrfService::verifyRequest()) {
            self::logFalloCsrf();
            http_response_code(403);

            // A un cliente que espera JSON hay que responderle JSON: si recibe
            // este texto plano, su r.json() lanza una excepción de parseo que
            // el front confunde con una caída de red ("Error de conexión") en
            // lugar de avisar de que la sesión expiró.
            if (self::requestWantsJson()) {
                header('Content-Type: application/json; charset=utf-8');
                exit(json_encode([
                    'success' => false,
                    'error' => 'csrf_invalido',
                    'message' => 'Su sesión expiró. Recargue la página e intente de nuevo.',
                ], JSON_UNESCAPED_UNICODE));
            }

            exit('Token de seguridad inválido o expirado. Recargue la página e intente de nuevo.');
        }

        /*
         * Sesión obligatoria en todo el sistema salvo pantallas de Login.
         * (Antes se excluían index/modulo/item y cualquier usuario podía pegar ?url=usuario sin sesión.)
         * PrivacidadController/AvisolegalController: deben verse ANTES de loguearse
         * (enlazadas desde login.php) y también por terceros que ni siquiera son
         * usuarios del sistema (Habeas Data no exige tener cuenta para consultarla).
         */
        if (!in_array($controllerName, ['LoginController', 'HealthController', 'PrivacidadController', 'AvisolegalController'], true)) {
            SessionManager::requireLogin();
        }

        /*
         * Permiso "ver" por URL para controladores dedicados (usuario/permisos, rol/permisos, etc.).
         * Dashboard y CRUD dinámico se validan dentro de cada controlador con PermisoService::can(ruta).
         */
        $rutaCompleta = $_GET['url'] ?? '';
        $usuarioJsonLookupMethods = [
            'uploadAsset',
            'lookupDocumento',
            'lookupDocumentoNumero',
            'lookupEmail',
            'lookupUsername',
            'lookupEmailTercero',
            'lookupIdentificacion',
        ];

        $empresaJsonApiMethods = ['uploadLogo', 'lookupNit', 'searchRepresentante', 'lookupRepresentante'];

        $sgdElaboracionJsonMethods = ['elaboracionUploadMedia', 'elaboracionImportWord', 'elaboracionImportWordFetch', 'elaboracionPreviewPdf'];

        /*
         * Endpoints JSON de la accion especial "configurar" de acad_exercise
         * (sub-lista de opciones/turnos/audio de referencia segun el tipo de
         * ejercicio) — no tienen item de menu propio (no aparecen en ningun
         * breadcrumb), asi que el fallback generico de
         * PermisoService::resolveItemAccionId() caeria al segmento raiz
         * "acad", que tampoco existe como item (solo existen rutas completas
         * como acad/practice, acad/study, etc.), dejando estos endpoints
         * inalcanzables para cualquier usuario que no sea superadmin. Se
         * validan aqui explicitamente contra acad_exercise/configurar, el
         * mismo permiso que cada metodo del controller ya vuelve a revisar
         * internamente.
         */
        $acadExerciseConfigJsonMethods = ['exerciseOptions', 'exerciseWordBank', 'exerciseSentenceOrder', 'exerciseDialogueTurns', 'exerciseTrueFalseStatements', 'exerciseCategorize', 'exerciseSpellingWords', 'exerciseClockItems', 'exerciseNumberDrillItems', 'exerciseReferenceAudio', 'audioLibrary'];

        /* Latido de actividad: para todo usuario logueado, no solo quien puede ver el reporte de sesiones. */
        $sesionesJsonMethods = ['ping'];

        /*
         * Acciones POST de sihos/cruce: su URL (sihos/cruceX) no tiene ítem de menú propio, así
         * que el fallback genérico de PermisoService::resolveItemAccionId() caería al segmento
         * raíz "sihos" — el ítem "Conexión SIHOS" (config de conexión), que no tiene relación con
         * estas acciones del reporte. Se validan explícitamente contra sihos/cruce en su lugar.
         */
        $sihosCruceAccionMethods = [
            'cruceEliminarDetaPlan',
            'cruceReversarCuentaInesperada',
            'cruceReclasificarCuentaVigenciaAnterior',
            'cruceConstruirDetaPlan',
            'cruceEliminarPortionDetaPlan',
            'cruceAuditarReferencias',
            'cruceReclasificarCuentaVigenciaActual',
        ];

        /*
         * Misma razón que $sihosCruceAccionMethods: sihos/nominaPilaExportar
         * no tiene ítem de menú propio (es la descarga .xlsx del reporte
         * sihos/nominaPila), así que sin este caso especial caería al
         * fallback genérico de PermisoService::resolveItemAccionId() sobre
         * el segmento raíz "sihos" (Conexión SIHOS), sin relación con el
         * reporte de nómina.
         */
        $sihosNominaPilaAccionMethods = ['nominaPilaExportar'];

        /*
         * Misma razón: sihos/deterioroDatos (JSON server-side de la tabla de
         * detalle) y sihos/deterioroExportar (CSV) no tienen ítem de menú
         * propio — su pantalla es sihos/deterioro.
         */
        $sihosDeterioroAccionMethods = ['deterioroDatos', 'deterioroExportar'];

        /* Misma razón: sihos/facturacionEstado (avance JSON del trabajo en segundo plano), sihos/facturacionDatos (JSON server-side de las dos tablas) y sihos/facturacionExportar (CSV) — su pantalla es sihos/facturacion. */
        $sihosFacturacionAccionMethods = ['facturacionEstado', 'facturacionDatos', 'facturacionExportar'];

        /* Misma razón: sihos/cartera2193Estado (avance JSON del cálculo en segundo plano) y sihos/cartera2193Detalle (modal de facturas de una celda) — su pantalla es sihos/cartera2193. */
        $sihosCartera2193AccionMethods = ['cartera2193Estado', 'cartera2193Detalle'];

        /* Misma razón: sihos/liquidacionEstado (avance JSON del cálculo en segundo plano) y sihos/liquidacionDescargar (CSV) — su pantalla es sihos/liquidacion. */
        $sihosLiquidacionAccionMethods = ['liquidacionEstado', 'liquidacionDescargar', 'liquidacionDetalle', 'liquidacionCorregir', 'liquidacionAnular'];

        /* Misma razón: sihos/ordenesLiquidacionEstado (avance JSON) y sihos/ordenesLiquidacionDescargar (CSV) — su pantalla es sihos/ordenesLiquidacion. */
        $sihosOrdenesLiquidacionAccionMethods = ['ordenesLiquidacionEstado', 'ordenesLiquidacionDescargar'];

        /* Misma razón: sihos/documentosContablesEstado (avance JSON) y sihos/documentosContablesDescargar (.xlsx) — su pantalla es sihos/documentosContables. */
        $sihosDocumentosContablesAccionMethods = ['documentosContablesEstado', 'documentosContablesDescargar'];

        /* Misma razón: sihos/auxiliarEstado (avance JSON), sihos/auxiliarDatos (tabla JSON server-side) y sihos/auxiliarDescargar (.xlsx) — su pantalla es sihos/auxiliar. */
        $sihosAuxiliarAccionMethods = ['auxiliarEstado', 'auxiliarDescargar', 'auxiliarDatos'];

        /*
         * Misma razón: sihos/auditoriaGlosaBuscarAdministradora (autocompletado
         * AJAX del filtro de administradora) no tiene ítem de menú propio — su
         * pantalla es sihos/auditoriaGlosa.
         */
        $sihosAuditoriaGlosaAccionMethods = [
            'auditoriaGlosaBuscarAdministradora',
            'auditoriaGlosaDatos',
            'auditoriaGlosaExportar',
            'auditoriaGlosaExportarConcluirCsv',
            'auditoriaGlosaConcluirDirecto',
        ];

        /*
         * Misma razón: sihos/nominaPilaCorreccionAplicar (la escritura AJAX
         * de la pantalla de corrección) no tiene ítem de menú propio — su
         * pantalla es sihos/nominaPilaCorreccion. El permiso fino ('guardar')
         * se re-valida dentro del propio controller; aquí solo se evita que
         * caiga al fallback genérico sobre el segmento raíz "sihos".
         */
        $sihosNominaPilaCorreccionAccionMethods = ['nominaPilaCorreccionAplicar'];

        /*
         * Misma razón: sihos/nominaPlanillaIntegradaAplicar (la escritura
         * AJAX de la pantalla "Planilla Integrada vs SIHOS") no tiene ítem
         * de menú propio — su pantalla es sihos/nominaPlanillaIntegrada. El
         * permiso fino ('guardar') se re-valida dentro del propio
         * controller; aquí solo se evita que caiga al fallback genérico
         * sobre el segmento raíz "sihos".
         */
        $sihosNominaPlanillaIntegradaAccionMethods = ['nominaPlanillaIntegradaAplicar'];

        /*
         * Misma razón: estas acciones AJAX de sihos/interfazLaboratorio no
         * coinciden con la ruta exacta del ítem de menú ('sihos/interfazLaboratorio'),
         * así que sin este caso especial caerían al fallback genérico sobre
         * el segmento raíz "sihos" (Conexión SIHOS). El permiso fino
         * ('procesar'/'guardar'/'eliminar', según la acción) se re-valida
         * dentro del propio controller — aquí solo se exige 'ver' sobre el
         * ítem real de la pantalla.
         */
        $sihosInterlabAccionMethods = [
            'interfazLaboratorioProcesarResultado',
            'interfazLaboratorioProcesarSolicitud',
            'interfazLaboratorioHomologacionGuardar',
            'interfazLaboratorioHomologacionEliminar',
        ];

        /*
         * Misma razón: estas acciones de sihos/tarifaProcedimiento (descarga
         * de plantilla, confirmar la carga) no coinciden con la ruta exacta
         * del ítem de menú, así que sin este caso especial caerían al
         * fallback genérico sobre el segmento raíz "sihos"
         * (Conexión SIHOS). El permiso fino ('confirmar') se re-valida dentro
         * del propio controller para tarifaProcedimientoConfirmar — aquí solo
         * se exige 'ver' sobre el ítem real de la pantalla.
         */
        $sihosTarifaProcedimientoAccionMethods = [
            'tarifaProcedimientoPlantilla',
            'tarifaProcedimientoConfirmar',
        ];

        if (SessionManager::userLogged()
            && $controllerName === 'UsuarioController'
            && in_array($method, $usuarioJsonLookupMethods, true)
            && class_exists('PermisoService')
            && !PermisoService::canUsuarioFormApi()) {
            self::logAccesoDenegado("{$controllerName}::{$method} sin permiso de formulario de usuario");
            http_response_code(403);
            header('Content-Type: application/json; charset=utf-8');
            echo json_encode(['ok' => false, 'error' => 'Sin permiso'], JSON_UNESCAPED_UNICODE);
            exit;
        }

        if (SessionManager::userLogged()
            && $controllerName === 'ItemController'
            && class_exists('PermisoService')
            && !PermisoService::isSuperAdminSession()) {
            self::logAccesoDenegado("{$controllerName}::{$method} requiere superadministrador");
            http_response_code(403);
            exit('Acceso denegado. Solo superadministrador.');
        }

        if (SessionManager::userLogged()
            && !in_array($controllerName, ['LoginController', 'HealthController', 'PrivacidadController', 'AvisolegalController', 'DashboardController', 'ModuleController', 'ContextController', 'CuentaController'], true)
            && class_exists('PermisoService')
            && !($controllerName === 'UsuarioController' && in_array($method, $usuarioJsonLookupMethods, true))
            && !($controllerName === 'EmpresaController' && in_array($method, $empresaJsonApiMethods, true))
            && !($controllerName === 'SesionesController' && in_array($method, $sesionesJsonMethods, true))
            && !($controllerName === 'SgdController'
                && in_array($method, $sgdElaboracionJsonMethods, true)
                && (
                    ($method === 'elaboracionPreviewPdf'
                        && (PermisoService::can('sgd/elaboracion', 'ver') || PermisoService::can('sgd/documentos', 'ver')))
                    || ($method !== 'elaboracionPreviewPdf' && PermisoService::can('sgd/elaboracion', 'ver'))
                ))
            && !($controllerName === 'SihosController'
                && in_array($method, $sihosCruceAccionMethods, true)
                && PermisoService::can('sihos/cruce', 'ver'))
            && !($controllerName === 'SihosController'
                && in_array($method, $sihosNominaPilaAccionMethods, true)
                && PermisoService::can('sihos/nominaPila', 'ver'))
            && !($controllerName === 'SihosController'
                && in_array($method, $sihosDeterioroAccionMethods, true)
                && PermisoService::can('sihos/deterioro', 'ver'))
            && !($controllerName === 'SihosController'
                && in_array($method, $sihosFacturacionAccionMethods, true)
                && PermisoService::can('sihos/facturacion', 'ver'))
            && !($controllerName === 'SihosController'
                && in_array($method, $sihosCartera2193AccionMethods, true)
                && PermisoService::can('sihos/cartera2193', 'ver'))
            && !($controllerName === 'SihosController'
                && in_array($method, $sihosLiquidacionAccionMethods, true)
                && PermisoService::can('sihos/liquidacion', 'ver'))
            && !($controllerName === 'SihosController'
                && in_array($method, $sihosOrdenesLiquidacionAccionMethods, true)
                && PermisoService::can('sihos/ordenesLiquidacion', 'ver'))
            && !($controllerName === 'SihosController'
                && in_array($method, $sihosDocumentosContablesAccionMethods, true)
                && PermisoService::can('sihos/documentosContables', 'ver'))
            && !($controllerName === 'SihosController'
                && in_array($method, $sihosAuxiliarAccionMethods, true)
                && PermisoService::can('sihos/auxiliar', 'ver'))
            && !($controllerName === 'SihosController'
                && in_array($method, $sihosAuditoriaGlosaAccionMethods, true)
                && PermisoService::can('sihos/auditoriaGlosa', 'ver'))
            && !($controllerName === 'SihosController'
                && in_array($method, $sihosNominaPilaCorreccionAccionMethods, true)
                && PermisoService::can('sihos/nominaPilaCorreccion', 'ver'))
            && !($controllerName === 'SihosController'
                && in_array($method, $sihosNominaPlanillaIntegradaAccionMethods, true)
                && PermisoService::can('sihos/nominaPlanillaIntegrada', 'ver'))
            && !($controllerName === 'SihosController'
                && in_array($method, $sihosInterlabAccionMethods, true)
                && PermisoService::can('sihos/interfazLaboratorio', 'ver'))
            && !($controllerName === 'SihosController'
                && in_array($method, $sihosTarifaProcedimientoAccionMethods, true)
                && PermisoService::can('sihos/tarifaProcedimiento', 'ver'))
            && !($controllerName === 'AcadController'
                && in_array($method, $acadExerciseConfigJsonMethods, true)
                && PermisoService::can('acad_exercise', 'configurar'))
            // Audio de un intento: sin ítem de menú propio; AcadAttemptService
            // decide por intento (dueño o calificador de la misma empresa).
            && !($controllerName === 'AcadController' && $method === 'audioIntento')
            && !PermisoService::can($rutaCompleta, 'ver')) {
            self::logAccesoDenegado("sin permiso 'ver' sobre {$rutaCompleta}");
            http_response_code(403);

            // Mismo motivo que el bloque CSRF de arriba: un cliente que espera
            // JSON (fetch/XHR) no debe recibir texto plano — su r.json() lanza
            // una excepción de parseo que el front confunde con una caída de
            // red ("Error de conexión") en vez de avisar que es un permiso.
            if (self::requestWantsJson()) {
                header('Content-Type: application/json; charset=utf-8');
                exit(json_encode([
                    'ok' => false,
                    'success' => false,
                    'message' => 'Acceso denegado.',
                ], JSON_UNESCAPED_UNICODE));
            }

            exit('Acceso denegado.');
        }
    }
}