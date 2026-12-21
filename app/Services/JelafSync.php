<?php

namespace App\Services;

use App\Support\AuraSoftImport;
use App\Support\AuraSoftPassengers;
use App\Support\JelafClient;
use Illuminate\Http\UploadedFile;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use PhpOffice\PhpSpreadsheet\IOFactory;
use Throwable;

/**
 * Jelaf automático (2026-11-26, Turismo Cautivo; Julio's data): the reports Murano imports from Jelaf / AuraSoft, run by the
 * 22:00 scheduler and from Integración -> Jelaf automático at any moment. Every run is a transport_jelaf_runs row.
 *  - production: "Reporte producción por bus" (resumido F1, every company) of the range, imported with AuraSoftImport;
 *  - boarding:   "Control de Embarque" Resumen + Detalle of each travel day (one file per day and report), the Detalle
 *                imported into transport_boardings (a day's import replaces that day).
 * Each downloaded file is kept: KT-TOOLS/files/Turismo Cautivo (1025)/JELAF_INTEGRACION on a PC, storage/app/jelaf/archive on the server.
 */
class JelafSync
{
    public const REPORTS = [
        'production' => ['Producción por bus', 'Una fila por salida: bus, ruta, hora, pasajes por canal, encomiendas y exceso. Llena Producción por bus, Ventas del día, Reporte de salidas y Resumen del negocio.'],
        'boarding' => ['Control de Embarque', 'Un pasajero por fila: bus y salida, asiento, vendedor, fecha y hora de venta, boleto, monto, si embarcó y dónde. Para no embarcados, ocupación real y puntos de embarque.'],
        'passengers' => ['Pasajeros (DNI y teléfono)', 'Pasajeros Frecuentes: por cada boleto el documento, nombre, teléfono y correo de quien viaja. Llena la Base de pasajeros.'],
        'ahead' => ['Pasajes vendidos por adelantado', 'El Control de Embarque de los próximos 14 días: lo vendido hasta hoy en cada salida. Llena el tablero Programación.'],
        // 2026-12-07: Jelaf Programación (another Jelaf site, another login), also at 22:00 (user: "que se actualicen a las 10pm").
        'roster' => ['Rol de salidas (tripulación)', 'Por cada salida: bus y placa, piloto, copiloto y terramoza con sus licencias, ruta, servicio, hora y hora de taller. De 7 días atrás a 14 adelante.'],
        'times' => ['Tiempos entre oficinas', 'Cuánto dura cada ruta por servicio (origen, destino, horas de viaje). Para la hora de llegada esperada.'],
        'catalog' => ['Resto del menú de Jelaf (catálogo)', 'Los demás reportes del menú (fecha abierta, notas de crédito, depósitos, ocupabilidad, comisiones, por cajero...), un archivo por reporte y día. Ver JelafCatalog.'],
        'cards' => ['Tarjetas de crédito (venta y encomiendas)', 'Cada cobro con tarjeta de pasajes, encomiendas y exceso: fecha, oficina, punto de venta, cajero, tarjeta, comprobante e importe. Llena la conciliación de tarjetas del tab Caja.'],
        'excess' => ['Liquidación Detallada Excesos', 'Cada cobro de exceso de equipaje y custodia: fecha, sucursal, punto de venta, cajero, comprobante, cliente, importe, tipo de pago y qué se cobró. Llena el exceso de equipaje del tab Caja.'],
        'units' => ['Liquidación de Unidades', 'Por bus, salida y boleto: lo vendido en pasajes y encomiendas, la comisión y el neto (solo el formato por boleto). Llena Liquidación por bus.'],
        'boxbook' => ['Informes de Caja (gastos e ingresos)', 'Los gastos y los ingresos de caja de cada día por oficina y punto de venta. Llena gastos e ingresos del tab Caja y los gastos con bus de Liquidación por bus.'],
        'postponed' => ['Boletos Postergados', 'Cada boleto al que se le cambió la fecha de viaje: punto de venta, cliente, precio, destino, fechas de venta, de viaje y de postergación, quién lo recibió y quién lo postergó. Llena Postergados del tab Devoluciones y cambios.'],
        'web' => ['Ventas Web (web, RedBus, Kupos)', 'Cada boleto vendido por internet: fecha de venta, documento, pasajero, fecha de viaje, ruta, servicio, orden e importe, agrupado por canal (Web, RedBus, Kupos, kiosco). Llena Ventas por internet del tab Canales.'],
        'cash' => ['Caja (punto de venta y anulados)', 'Por cada punto de venta y día: pasajes, encomiendas y exceso con efectivo, Yape y tarjetas, ingresos y egresos de caja; y los boletos anulados con su cajero. Llena el tab Caja.'],
    ];

    /** The tabs of Integración -> Jelaf automático (user, 2026-12-07): the reports site (AuraSoft) and Programación. */
    public const GROUPS = [
        'aurasoft' => ['AuraSoft (reportes)', ['production', 'boarding', 'passengers', 'ahead', 'cash', 'web', 'postponed', 'excess', 'units', 'boxbook', 'cards', 'catalog']],
        'programacion' => ['Programación', ['roster', 'times']],
    ];

    /**
     * Where each report comes from in Jelaf (user, 2026-12-05: "indica desde qué link, formulario y qué variables usas"):
     * the screen of Jelaf's Reporte Gerencial, its API (JelafClient) and the variables Murano sends. Keep in step with JelafClient.
     */
    public const SOURCES = [
        'production' => ['screen' => 'Producción por bus (Resumido, Formato 1)', 'api' => 'ProduccionParaBus/ProduccionParaBusResumenExcel',
            'vars' => ['fechaI' => 'Desde (dd/mm/aaaa)', 'fechaF' => 'Hasta (dd/mm/aaaa)', 'empresa' => 'TODOS (Codi_empresa 0)', 'suc / ptventa / cajero' => '0 = todos',
                'unidad' => 'vacío = todos los buses', 'Tip_Rpt' => '1 (resumido)', 'Formato' => 'F1']],
        'boarding' => ['screen' => 'Control de Embarque (Detalle y Resumen por punto de embarque)', 'api' => 'ControlEmbarque/ControlEmbarqueDetalleExcel + ControlEmbarque/ControlEmbarqueResumenExcelxPuntoEmbarque',
            'vars' => ['CodiEmpresa' => '1 (GUIAME SEÑOR CAUTIVO S.A.C.)', 'FechaViaje' => 'un día de viaje (dd/mm/aaaa), uno por llamada', 'OrigenBus / DestinoBus' => '0 = todos',
                'HoraViaje' => 'vacío = todas', 'CodProgramacion' => '0 = todas', 'RDRPT' => '1']],
        'passengers' => ['screen' => 'Reporte de Pasajeros Frecuentes (Formato 1, detallado)', 'api' => 'ReportePasajerosFrecuentes/pasajeros-frecuentes-excel (antes Pasaje/ListEmpresa, ListOficina, ListTipoDocumento)',
            'vars' => ['Fec_Ini' => 'Desde (dd/mm/aaaa)', 'Fec_Fin' => 'Hasta (dd/mm/aaaa)', 'TipoFec' => '1 (fecha de viaje)', 'All_Emp' => '0 = todas las empresas',
                'Org_Idx / Des_Idx / TD / Dni / Serie / Numero / Nombre' => 'vacío = sin filtro', 'Formato' => 'Formato1']],
        'ahead' => ['screen' => 'Control de Embarque (Detalle), días futuros', 'api' => 'ControlEmbarque/ControlEmbarqueDetalleExcel',
            'vars' => ['CodiEmpresa' => '1 (GUIAME SEÑOR CAUTIVO S.A.C.)', 'FechaViaje' => 'cada día desde hoy hasta 13 días adelante', 'OrigenBus / DestinoBus' => '0 = todos',
                'HoraViaje' => 'vacío = todas', 'CodProgramacion' => '0 = todas', 'RDRPT' => '1']],
        'roster' => ['screen' => 'SoftProgramación -> Reportes -> Rol de salidas diarias (usuario 359)', 'api' => 'programacion/RolDeSalidas/Listar_RolDeSalidas',
            'vars' => ['Fecha_inicio / Fecha_fin' => 'Desde / Hasta (dd/mm/aaaa)', 'chkEmpresas' => 'true (todas las empresas)',
                'Cod_empresa / sucursal / ruta / servicio' => '0 = todos', 'Cod_unidad / chofer / copiloto / ayudante / boletero' => 'vacío = todos']],
        'times' => ['screen' => 'SoftProgramación -> Configuración de Viajes -> Distancia entre ciudades (usuario 359)', 'api' => 'programacion/DistanciaCiudades/ListarTiempoOficina',
            'vars' => ['Codi_Sucursal / Codi_Ruta / Codi_Servicio' => '0 = todos (no lleva fechas)']],
        'cards' => ['screen' => 'Tarjetas de crédito (venta y encomiendas) (G04 en el menú)', 'api' => 'ReporteTarjetaCredVentayEnco/ReporteTarjetaCreditoPasa + ReporteTarjetaCreditoEnco + ReporteTarjetaCreditoExcesos',
            'vars' => ['CODI_EMPRESA' => '1 (GUIAME SEÑOR CAUTIVO S.A.C.)', 'FECH_INICIO / FECH_FIN' => 'Desde / Hasta (dd/mm/aaaa), máximo 7 días por llamada', 'RDRPT' => '1 pasajes, 2 encomiendas, 3 exceso (una llamada cada uno)',
                'TIPO_PAGO / ST' => 'pasajes: 12 / T (sin anulados); otros: vacío', 'CODI_OFICINA / CODI_PTOVENTA / CODI_RUTA / CODI_USUARIO' => '0 = todos', 'CODI_TARJETA / CODI_BANCO / SERIE / NUMERO' => 'vacío = todos', 'agrupado' => 'false']],
        'excess' => ['screen' => 'Reporte Liquidación Detallada Excesos (G03 en el menú)', 'api' => 'ReporteLiqDetExcesos/get-reporte-liquidacionDE-excel-list',
            'vars' => ['empresa' => '0 (TODOS)', 'razonsocial' => 'TODOS', 'fecha / fecha1' => 'Desde / Hasta (dd/mm/aaaa), máximo 7 días por llamada', 'sucursal / Pventa / usuario' => '0 = todos', 'tipoDocumento' => 'vacío = todos']],
        'units' => ['screen' => 'Liquidación de Unidades (G34 de Jelaf, no está en tu menú)', 'api' => 'LiqUnidades/liquidacion-unidades-list-excel',
            'vars' => ['Emp_Idx' => '1 (GUIAME SEÑOR CAUTIVO S.A.C.)', 'Fec_Ini / Fec_Fin' => 'Desde / Hasta (dd/mm/aaaa), máximo 7 días por llamada', 'Tip_Rpt / opcion' => '1 Resumido, 2 Detallado, 3 Detallado x Boleto (una llamada cada uno)',
                'Tip_Flt' => '0 (pasajes, encomiendas y giros)', 'Tipo' => '1 (con intermedios)', 'Org_Und / PVt_Idx / Des_Idx / Pro_Idx / Und_Idx / Usr_Idx' => 'vacío = todos']],
        'boxbook' => ['screen' => 'Informes de Caja (gastos e ingresos) (G09 en el menú)', 'api' => 'ReporteInfoCajaGastosIngresos/ReporteInformeIngresosListExcel + ReporteInformeGastosListExcel',
            'vars' => ['CODI_EMPRESA' => '1 (GUIAME SEÑOR CAUTIVO S.A.C.)', 'FECH_INICIO / FECH_FIN' => 'un día (dd/mm/aaaa), uno por llamada', 'RDRPT' => '2 ingresos / 1 gastos', 'RDtipoRPT' => '3', 'RDFormato' => 'F1',
                'CODI_OFICINA / CODI_PTOVENTA / CODI_USUARIO' => '0 = todos', 'CODI_GASTO / CODI_BUS' => 'vacío = todos', 'ChkAnulBoletos / ChkIncluyeDepositoen' => 'false']],
        'postponed' => ['screen' => 'Boletos Postergados (G13 en el menú)', 'api' => 'BoletosPostergados/boletos-postergados-list-excel',
            'vars' => ['Emp_Idx' => '1 (GUIAME SEÑOR CAUTIVO S.A.C.)', 'Fec_Ini / Fec_Fin' => 'un día de postergación (dd/mm/aaaa), uno por llamada', 'Suc_Idx / PVt_Idx / Usr_Idx' => 'vacío = todos']],
        'web' => ['screen' => 'Reporte de Ventas Web (Excel)', 'api' => 'ReporteVentasWeb/ventas-web-excel',
            'vars' => ['RD_FECHA' => '0 (fecha de venta)', 'FECHA_VENTA_INI / FECHA_VENTA_FIN' => 'Desde / Hasta (dd/mm/aaaa), máximo 7 días por llamada', 'FECHA_VIAJE_INI / FIN' => '01/01/1900 (sin filtro)',
                'RD_VENTA_WEB' => '1', 'CODI_EMPRESA / COD_SUC / COD_PVENTA / COD_USER / COD_ORIGEN / COD_DEST' => '0 = todos', 'AGENCIA' => 'vacío = todas',
                'CHK_ACTIVO / CHK_ANUL / CHK_FECHA_ABIERTA / CHK_ORDEMITIDA' => 'true (activos, anulados, fecha abierta, órdenes emitidas)']],
        'cash' => ['screen' => 'Reporte Por Punto De Venta y Sucursal + Documentos Anulados (pasajes)', 'api' => 'ReportePtoVentaySucursal/ReportePtoVentaySucursalExcel + ReporteDocumentosAnulados/boletos-anulados-excel',
            'vars' => ['Codi_empresa / Emp_Idx' => '1 (GUIAME SEÑOR CAUTIVO S.A.C.)', 'fechaI / fechaF' => 'un día de venta (dd/mm/aaaa), uno por llamada',
                'suc / ptventa / tipoPago' => '0 / vacío = todos', 'ChkPasajes / Encomiendas / Excesos / Caja' => 'true', 'RDRPT (anulados)' => '1 (pasajes)']],
    ];

    /**
     * JELAF_INTEGRACION layout (user, 2026-12-09): every report folder holds only two subfolders, JUAN (what the user
     * downloaded or uploaded by hand) and SUB (what Murano downloads by itself); report folders updated by Murano end in
     * --AUTOMATICO. OLD = paths used before: protocol_prod_jelaf maps the server's old paths, organizeArchive() moves them.
     */
    public const JUAN = 'Bajados por Juan';

    /** --code of transport:jelaf-sync: only these JelafCatalog reports in a 'catalog' run (a backfill one report at a time). */
    public static ?array $catalogOnly = null;

    public const SUB = 'Bajados por Jarvis--AUTOMATICO';

    public const AUTO = [
        'production' => 'G01 Reporte Produccion Para Bus--AUTOMATICO/'.self::SUB,
        'passengers' => 'G05 Pasajeros Frecuentes--AUTOMATICO/'.self::SUB,
        // Named like Jelaf's menu, Reportes Pasajes R1 / R2 (user, 2026-12-09).
        'detail' => 'R2 Control Emb. Detallado--AUTOMATICO/'.self::SUB,
        'summary' => 'R1 Control Emb. Resumido--AUTOMATICO/'.self::SUB,
        'roster' => '08 Programacion--AUTOMATICO/'.self::SUB,
        // One folder per Jelaf report / link (user, 2026-12-09: "1 folder por cada reporte para identificar bien los nombres vs los link").
        'cash' => 'GX24 Reporte Por Punto De Venta y Sucursal--AUTOMATICO/'.self::SUB,
        'cancel' => 'G06 Documentos Anulados--AUTOMATICO/'.self::SUB,
        'postponed' => 'G13 Boletos Postergados--AUTOMATICO/'.self::SUB,
        'cards' => 'G04 Tarjetas de credito (venta y encomiendas)--AUTOMATICO/'.self::SUB,
        'excess' => 'G03 Reporte Liquidacion Detallada Excesos--AUTOMATICO/'.self::SUB,
        'units' => 'GX34 Liquidacion de Unidades--AUTOMATICO/'.self::SUB,
        'boxbook' => 'G09 Informes de Caja (gastos e ingresos)--AUTOMATICO/'.self::SUB,
        'web' => 'G02 Reporte ventas web--AUTOMATICO/'.self::SUB,
    ];

    /** Old server paths -> new ones (the specific automatic subfolders first, then any other path under an old top folder). */
    public const OLD = [
        '01 Produccion por Bus/Nocturno/' => 'G01 Reporte Produccion Para Bus--AUTOMATICO/'.self::SUB.'/',
        '01 Produccion por Bus/Nocturno--AUTOMATICO/' => 'G01 Reporte Produccion Para Bus--AUTOMATICO/'.self::SUB.'/',
        'G01 Reporte Produccion Para Bus--AUTOMATICO/Nocturno/' => 'G01 Reporte Produccion Para Bus--AUTOMATICO/'.self::SUB.'/',
        '05 Pasajeros Frecuentes/Nocturno/' => 'G05 Pasajeros Frecuentes--AUTOMATICO/'.self::SUB.'/',
        '05 Pasajeros Frecuentes/Nocturno--AUTOMATICO/' => 'G05 Pasajeros Frecuentes--AUTOMATICO/'.self::SUB.'/',
        'G05 Pasajeros Frecuentes--AUTOMATICO/Nocturno/' => 'G05 Pasajeros Frecuentes--AUTOMATICO/'.self::SUB.'/',
        '06 Control de Embarque/Detalle--AUTOMATICO/' => '06 Control de Embarque--AUTOMATICO/'.self::SUB.'/',
        '06 Control de Embarque/Resumen--AUTOMATICO/' => '06 Control de Embarque--AUTOMATICO/'.self::SUB.'/',
        '06 Control de Embarque/Descargado_Jelaf_ControlEmbarqueDetalle/' => '06 Control de Embarque--AUTOMATICO/'.self::SUB.'/',
        '06 Control de Embarque/Descargado_Jelaf_ControlEmbarqueResumen/' => '06 Control de Embarque--AUTOMATICO/'.self::SUB.'/',
        '06 Control de Embarque--AUTOMATICO/Detalle/' => '06 Control de Embarque--AUTOMATICO/'.self::SUB.'/',
        '06 Control de Embarque--AUTOMATICO/Resumen/' => '06 Control de Embarque--AUTOMATICO/'.self::SUB.'/',
        '08 Programacion/Rol de salidas--AUTOMATICO/' => '08 Programacion--AUTOMATICO/'.self::SUB.'/',
        '08 Programacion/Rol de salidas/' => '08 Programacion--AUTOMATICO/'.self::SUB.'/',
        '08 Programacion--AUTOMATICO/Rol de salidas/' => '08 Programacion--AUTOMATICO/'.self::SUB.'/',
        '09 Caja--AUTOMATICO/Anulados ' => 'G06 Documentos Anulados--AUTOMATICO/'.self::SUB.'/Anulados ',
        '09 Caja--AUTOMATICO/PuntoVenta ' => 'GX24 Reporte Por Punto De Venta y Sucursal--AUTOMATICO/'.self::SUB.'/PuntoVenta ',
        '01 Produccion por Bus/' => 'G01 Reporte Produccion Para Bus--AUTOMATICO/'.self::SUB.'/',
        '05 Pasajeros Frecuentes/' => 'G05 Pasajeros Frecuentes--AUTOMATICO/'.self::SUB.'/',
        '06 Control de Embarque/' => '06 Control de Embarque--AUTOMATICO/'.self::SUB.'/',
        '08 Programacion/' => '08 Programacion--AUTOMATICO/'.self::SUB.'/',
        // Reports no longer asked for (2026-12-15): the server's old folder lands in the --VACIO-EXCLUIDO one.
        'G15 Reporte Descuento Boletos--AUTOMATICO/' => 'G15 Reporte Descuento Boletos--VACIO-EXCLUIDO/',
        'G22 Reporte De Deposito--AUTOMATICO/' => 'G22 Reporte De Deposito--VACIO-EXCLUIDO/',
        'GX17 Reporte Cliente Credito--AUTOMATICO/' => 'GX17 Reporte Cliente Credito--VACIO-EXCLUIDO/',
        'GX23 Reporte De Ocupabilidad--AUTOMATICO/' => 'GX23 Reporte De Ocupabilidad--VACIO-EXCLUIDO/',
    ];

    /** Report folders before -> after taking the number and name of Jelaf's menu as the user sees it (2026-12-09). */
    public const RENAMED = [
        '01 Produccion por Bus' => 'G01 Reporte Produccion Para Bus--AUTOMATICO',
        '01 Produccion por Bus--AUTOMATICO' => 'G01 Reporte Produccion Para Bus--AUTOMATICO',
        '02 Ventas Web' => 'G02 Reporte ventas web--AUTOMATICO',
        '02 Ventas Web--AUTOMATICO' => 'G02 Reporte ventas web--AUTOMATICO',
        '04 Excesos' => 'G03 Reporte Liquidacion Detallada Excesos--AUTOMATICO',
        'G03 Reporte Liquidacion Detallada Excesos' => 'G03 Reporte Liquidacion Detallada Excesos--AUTOMATICO',
        'GX34 Liquidacion de Unidades' => 'GX34 Liquidacion de Unidades--AUTOMATICO',
        'G09 Informes de Caja (gastos e ingresos)' => 'G09 Informes de Caja (gastos e ingresos)--AUTOMATICO',
        '05 Pasajeros Frecuentes' => 'G05 Pasajeros Frecuentes--AUTOMATICO',
        '05 Pasajeros Frecuentes--AUTOMATICO' => 'G05 Pasajeros Frecuentes--AUTOMATICO',
        '12 Documentos Anulados--AUTOMATICO' => 'G06 Documentos Anulados--AUTOMATICO',
        '07 Informes de Caja' => 'G09 Informes de Caja (gastos e ingresos)--AUTOMATICO',
        '13 Boletos Postergados' => 'G13 Boletos Postergados--AUTOMATICO',
        'G13 Boletos Postergados' => 'G13 Boletos Postergados--AUTOMATICO',
        // Not in the user's Jelaf menu (his profile doesn't show them): Jelaf's own number with an X (2026-12-09).
        '11 Punto de Venta y Sucursal--AUTOMATICO' => 'GX24 Reporte Por Punto De Venta y Sucursal--AUTOMATICO',
        '03 Liquidacion de Unidades' => 'GX34 Liquidacion de Unidades--AUTOMATICO',
    ];

    /** Files Murano downloaded that belong to one Jelaf report's own folder (by name), wherever they are found. */
    public const ROUTE = [
        '/^ControlEmbarqueResumen_/' => 'R1 Control Emb. Resumido--AUTOMATICO',
        '/^ControlEmbarqueDetalle_/' => 'R2 Control Emb. Detallado--AUTOMATICO',
        '/^(PuntoVenta |PtoVenta_)/' => 'GX24 Reporte Por Punto De Venta y Sucursal--AUTOMATICO',
        '/^(Anulados |Anulados_Pasajes_)/' => 'G06 Documentos Anulados--AUTOMATICO',
        '/^Postergados[_ ]/' => 'G13 Boletos Postergados--AUTOMATICO',
        '/^(Gastos_Caja[_ ]|Ingresos_Caja[_ ])/' => 'G09 Informes de Caja (gastos e ingresos)--AUTOMATICO',
        '/^VentasWeb /' => 'G02 Reporte ventas web--AUTOMATICO',
    ];

    /** A file of the automatic folder, or of an older place when it is only there. */
    public static function autoFile(string $key, string $name): string
    {
        $new = self::archiveDir(self::AUTO[$key]).'/'.$name;
        if (is_file($new)) {
            return $new;
        }
        $top = dirname(self::AUTO[$key]);
        $legacy = ['production' => ['Nocturno'], 'passengers' => ['Nocturno'], 'roster' => ['Rol de salidas'],
            'detail' => ['Detalle', 'Descargado_Jelaf_ControlEmbarqueDetalle'], 'summary' => ['Resumen', 'Descargado_Jelaf_ControlEmbarqueResumen']];
        $paths = array_map(fn ($d) => rtrim("$top/$d", '/'), array_merge([''], $legacy[$key] ?? []));
        if (in_array($key, ['cash', 'cancel'], true)) {
            $paths = array_merge($paths, ['09 Caja--AUTOMATICO/'.self::SUB, '09 Caja--AUTOMATICO']);
        }
        if (in_array($key, ['detail', 'summary'], true)) {
            $paths[] = '06 Control de Embarque--AUTOMATICO/'.self::SUB;
        }
        foreach ($paths as $d) {
            if (is_file($f = self::archiveDir($d).'/'.$name)) {
                return $f;
            }
        }

        return $new;
    }

    public static function companyId(): int
    {
        return (int) DB::table('companies')->where('name', 'like', 'Turismo Cautivo%')->whereNull('deleted_at')->value('id');
    }

    public static function archiveDir(string $sub): string
    {
        return is_dir(base_path('KT-TOOLS/files/Turismo Cautivo (1025)/JELAF_INTEGRACION'))
            ? base_path('KT-TOOLS/files/Turismo Cautivo (1025)/JELAF_INTEGRACION/'.$sub)
            : storage_path('app/jelaf/archive/'.$sub);
    }

    /** Moves files still under an OLD path into its new folder (no subfolders, 2026-12-09); empty old folders are removed. */
    /**
     * Puts JELAF_INTEGRACION in order (user, 2026-12-09: "dentro de cada folder: bajados por Juan y los automáticos, nada de
     * Subidos, Thundera ni nada de eso"): every file of a report folder ends in JUAN or, in the --AUTOMATICO folders, in SUB
     * when Murano downloaded it (its name says so). Old top names gain --AUTOMATICO; "90 Prueba Caja" (Jarvis's test) goes
     * to Caja. Same name already there: same size = drop the copy, other size = keep both. Returns the files moved.
     */
    /** A file name Murano itself gave (downloaded by the sync): it belongs in SUB, any other in JUAN. */
    public const AUTO_NAME = '/^(ControlEmbarque(Detalle|Resumen)_|RolDeSalidas |Anulados |PuntoVenta |Anulados_Pasajes_|G[X]?\d\d [^ ]*\d{4}-\d\d-\d\d\.xlsx$|Gastos_Caja[_ ]|Ingresos_Caja[_ ]|Postergados[_ ]|PtoVenta_)|\(bajado /';

    /**
     * "<report folder>/<sub>" where organizeArchive() keeps a file of that name: SUB when Murano named it, else JUAN; what
     * Murano downloaded goes to the folder of its own Jelaf report (ROUTE). Every copy into the archive uses it, so the
     * organizer never moves it again (2026-12-21: 39 uploads were copied to JUAN and moved to SUB on every Wake-up).
     */
    public static function placeFor(string $folder, string $name): string
    {
        $sub = preg_match(self::AUTO_NAME, $name) ? self::SUB : self::JUAN;
        if ($sub === self::SUB) {
            foreach (self::ROUTE as $re => $to) {
                if (preg_match($re, $name)) {
                    $folder = $to;
                }
            }
        }

        return "$folder/$sub";
    }

    public static function organizeArchive(): int
    {
        $root = rtrim(str_replace('\\', '/', self::archiveDir('')), '/');
        if (! is_dir($root)) {
            return 0;
        }
        $tops = [];
        foreach (self::AUTO as $p) {
            $tops[dirname($p)] = true;
        }
        $moved = 0;
        $move = function (string $from, string $dir) use (&$moved) {
            @mkdir($dir, 0775, true);
            $to = $dir.'/'.basename($from);
            if (is_file($to)) {
                if (filesize($to) === filesize($from)) {
                    @unlink($from);

                    return;
                }
                $to = preg_replace('/(\.[^.]+)?$/', ' ('.substr(md5_file($from), 0, 6).')$1', $to, 1);
            }
            @rename($from, $to) && $moved++;
        };
        foreach (scandir($root) ?: [] as $top) {
            if ($top[0] === '.' || ! is_dir("$root/$top")) {
                continue;
            }
            // The Puente's folders (JelafBridge, 2026-12-16) are written only by Murano itself: left as they are.
            foreach (JelafBridge::ITEMS as $it) {
                if ($top === $it['folder'].'--AUTOMATICO') {
                    continue 2;
                }
            }
            // Folders renamed like Jelaf's menu (user, 2026-12-09: "el mismo nombre y número").
            $target = self::RENAMED[$top] ?? $top;
            foreach (array_keys($tops) as $t) {
                if ($top === str_replace('--AUTOMATICO', '', $t)) {
                    $target = $t;
                }
            }
            // Reports no longer asked for (2026-12-15): their folder ends in --VACIO-EXCLUIDO; the old LEEME goes.
            foreach (JelafCatalog::EXCLUDED as $code) {
                if (in_array($top, [JelafCatalog::ITEMS[$code]['folder'].'--AUTOMATICO', JelafCatalog::folder($code)], true)) {
                    $target = JelafCatalog::folder($code);
                    @unlink("$root/$top/LEEME--AUTOMATICO.txt");
                }
            }
            $it = new \RecursiveIteratorIterator(new \RecursiveDirectoryIterator("$root/$top", \FilesystemIterator::SKIP_DOTS), \RecursiveIteratorIterator::CHILD_FIRST);
            foreach ($it as $file) {
                $path = str_replace('\\', '/', $file->getPathname());
                if ($file->isDir()) {
                    @rmdir($path); // only an empty one goes

                    continue;
                }
                if (str_ends_with($path, '.part') || in_array($file->getFilename(), ['LEEME--AUTOMATICO.txt', 'LEEME--VACIO-EXCLUIDO.txt'], true)) {
                    continue;
                }
                $place = self::placeFor($target, $file->getFilename());
                if (dirname($path) !== "$root/$place") {
                    $move($path, "$root/$place");
                }
            }
            @rmdir("$root/$top"); // only when it was left empty
        }

        return $moved;
    }

    /**
     * LEEME--AUTOMATICO.txt in every --AUTOMATICO folder (user, 2026-12-09: "un txt que indique los datos del link y variables
     * que usas para bajar y a qué hora se ejecuta"), written from SOURCES so it never drifts from the code.
     */
    public static function writeReadmes(): int
    {
        $base = 'https://scautivo.2jelaf.net.pe/RepGerencial';
        $when = [
            'production' => ['Todos los días a las 22:00 (hora de Perú)', 'los últimos 3 días'],
            'passengers' => ['Todos los días a las 22:00 (hora de Perú)', 'de 2 días atrás a 14 días adelante (fecha de viaje)'],
            'boarding' => ['Todos los días a las 22:00 (hora de Perú)', 'ayer y hoy (fecha de viaje), un archivo por día'],
            'ahead' => ['Todos los días a las 22:00 (hora de Perú)', 'de hoy a 14 días adelante (lo vendido hasta el momento)'],
            'roster' => ['Todos los días a las 22:00 (hora de Perú)', 'de 7 días atrás a 14 días adelante'],
            'times' => ['Todos los días a las 22:00 (hora de Perú)', 'sin fechas (tabla completa)'],
            'cash' => ['Todos los días a las 22:00 (hora de Perú)', 'ayer y hoy (fecha de venta), un archivo por día'],
            'cancel' => ['Todos los días a las 22:00 (hora de Perú), junto con Punto de Venta', 'ayer y hoy, un archivo por día'],
            'cards' => ['Todos los días a las 22:00 (hora de Perú)', 'ayer y hoy, máximo 7 días por archivo; pasajes, encomiendas y exceso'],
            'excess' => ['Todos los días a las 22:00 (hora de Perú)', 'ayer y hoy (fecha de cobro), máximo 7 días por archivo'],
            'units' => ['Todos los días a las 22:00 (hora de Perú)', 'ayer y hoy, máximo 7 días por archivo; solo el formato por boleto'],
            'boxbook' => ['Todos los días a las 22:00 (hora de Perú)', 'ayer y hoy, un archivo de ingresos y uno de gastos por día'],
            'postponed' => ['Todos los días a las 22:00 (hora de Perú)', 'ayer y hoy (fecha de postergación), un archivo por día'],
            'web' => ['Todos los días a las 22:00 (hora de Perú)', 'ayer y hoy (fecha de venta), máximo 7 días por archivo'],
        ];
        $folders = ['G01 Reporte Produccion Para Bus--AUTOMATICO' => ['production'], 'G02 Reporte ventas web--AUTOMATICO' => ['web'],
            'G05 Pasajeros Frecuentes--AUTOMATICO' => ['passengers'], 'R1 Control Emb. Resumido--AUTOMATICO' => ['boarding'], 'R2 Control Emb. Detallado--AUTOMATICO' => ['boarding', 'ahead'],
            '08 Programacion--AUTOMATICO' => ['roster', 'times'], 'GX24 Reporte Por Punto De Venta y Sucursal--AUTOMATICO' => ['cash'],
            'G06 Documentos Anulados--AUTOMATICO' => ['cancel'], 'G13 Boletos Postergados--AUTOMATICO' => ['postponed'],
            'G03 Reporte Liquidacion Detallada Excesos--AUTOMATICO' => ['excess'], 'G04 Tarjetas de credito (venta y encomiendas)--AUTOMATICO' => ['cards'], 'GX34 Liquidacion de Unidades--AUTOMATICO' => ['units'],
            'G09 Informes de Caja (gastos e ingresos)--AUTOMATICO' => ['boxbook']];
        // Caja is two Jelaf reports, each with its own folder: Punto de Venta (cash) and Documentos Anulados (cancel).
        $src = self::SOURCES;
        $names = self::REPORTS;
        $src['cash'] = ['screen' => 'Reporte Por Punto De Venta y Sucursal', 'api' => 'ReportePtoVentaySucursal/ReportePtoVentaySucursalExcel',
            'vars' => ['Codi_empresa' => '1 (GUIAME SEÑOR CAUTIVO S.A.C.)', 'fechaI / fechaF' => 'un día de venta (dd/mm/aaaa), uno por llamada',
                'suc / ptventa' => '0 = todos', 'tipoPago' => 'vacío = todos', 'ChkPasajes / ChkEncomiendas / ChkExcesos / ChkCaja' => 'true']];
        $src['cancel'] = ['screen' => 'Reporte de Documentos Anulados (pasajes)', 'api' => 'ReporteDocumentosAnulados/boletos-anulados-excel',
            'vars' => ['Emp_Idx' => '1 (GUIAME SEÑOR CAUTIVO S.A.C.)', 'Fec_Ini / Fec_Fin' => 'un día (dd/mm/aaaa), uno por llamada', 'RDRPT' => '1 (pasajes)', 'Flg_Crd / Flg_Pss' => '1']];
        $names['cash'] = ['Punto de Venta y Sucursal', 'Por cada punto de venta y día: pasajes, encomiendas y exceso con efectivo, Yape y tarjetas, ingresos y egresos de caja. Llena el tab Caja.'];
        $names['cancel'] = ['Documentos Anulados', 'Cada boleto anulado del día con su cajero e importe. Llena los anulados del tab Caja.'];
        $n = 0;
        foreach ($folders as $folder => $keys) {
            $dir = self::archiveDir($folder);
            if (! is_dir($dir)) {
                continue;
            }
            $out = "QUÉ BAJA MURANO SOLO EN ESTE FOLDER\r\n(archivo generado por Murano -- no editar a mano; se reescribe en cada Wake-up / Pa Llevar)\r\n\r\n"
                ."Carpetas:\r\n  ".self::JUAN."  = lo que Juan bajó o subió a mano\r\n  ".self::SUB." = lo que baja Murano solo (servidor de producción)\r\n\r\n"
                ."Reglas con Jelaf: un pedido a la vez, 20 s de pausa entre pedidos, máximo 1 semana por pedido.\r\n"
                ."Solo funciona desde las IP registradas en Jelaf (producción). Usuario y clave: .env.jelaf (nunca aquí).\r\n";
            foreach ($keys as $k) {
                $s = $src[$k];
                $isProg = in_array($k, ['roster', 'times'], true);
                $out .= "\r\n==================================================\r\n".$names[$k][0]."\r\n==================================================\r\n"
                    .$names[$k][1]."\r\n\r\n"
                    .'Pantalla: '.$s['screen']."\r\n"
                    .'Link:     '.($isProg ? 'Jelaf SoftProgramación (otro sitio, otro usuario)' : $base.'/'.strtok($s['api'], '/').'/Index')."\r\n"
                    .'API:      '.$s['api']."\r\n"
                    .'Horario:  '.$when[$k][0]."\r\n"
                    .'Rango:    '.$when[$k][1]."\r\n"
                    ."Variables:\r\n";
                foreach ($s['vars'] as $v => $val) {
                    $out .= "  $v = $val\r\n";
                }
            }
            $out .= "\r\nActualizado: ".now()->format('Y-m-d H:i')."\r\n";
            $f = "$dir/LEEME--AUTOMATICO.txt";
            if (! is_file($f) || preg_replace('/Actualizado: .*/', '', file_get_contents($f)) !== preg_replace('/Actualizado: .*/', '', $out)) {
                file_put_contents($f, $out);
                $n++;
            }
        }

        // The reports no longer asked for (2026-12-15): their folder stays, named --VACIO-EXCLUIDO, saying why.
        foreach (JelafCatalog::EXCLUDED as $code) {
            $item = JelafCatalog::ITEMS[$code];
            $dir = self::archiveDir(JelafCatalog::folder($code));
            @mkdir($dir, 0775, true);
            $out = "REPORTE EXCLUIDO -- MURANO YA NO LO PIDE\r\n(archivo generado por Murano -- no editar a mano)\r\n\r\n"
                .$item['folder']."\r\n".$item['what']."\r\n\r\n"
                ."Desde el 15-12-2026 la corrida de las 22:00 ya no lo pide (pedido de Juan: \"dejar de pedir los que llegan vacíos\").\r\n"
                .($code === 'GX17' ? "Motivo: Jelaf respondía con su propio error (\"Object reference not set to an instance of an object\").\r\n"
                    : "Motivo: todas las noches llegaba vacío (\"sin datos\").\r\n")
                .'Pantalla de Jelaf: '.$base.'/'.$item['screen']."/Index\r\n"
                ."Para volver a pedirlo: quitarlo de JelafCatalog::EXCLUDED.\r\n";
            $f = "$dir/LEEME--VACIO-EXCLUIDO.txt";
            if (! is_file($f) || file_get_contents($f) !== $out) {
                file_put_contents($f, $out);
                $n++;
            }
        }

        foreach (JelafCatalog::active() as $code => $item) {
            $dir = self::archiveDir(JelafCatalog::folder($code));
            @mkdir($dir, 0775, true);
            $out = "QUÉ BAJA MURANO SOLO EN ESTE FOLDER\r\n(archivo generado por Murano -- no editar a mano; se reescribe en cada Wake-up / Pa Llevar)\r\n\r\n"
                ."Carpetas:\r\n  ".self::JUAN."  = lo que Juan bajó o subió a mano\r\n  ".self::SUB." = lo que baja Murano solo (servidor de producción)\r\n\r\n"
                ."Reglas con Jelaf: un pedido a la vez, 20 s de pausa entre pedidos.\r\n"
                ."Solo funciona desde las IP registradas en Jelaf (producción). Usuario y clave: .env.jelaf (nunca aquí).\r\n\r\n"
                ."==================================================\r\n".$item['folder']."\r\n==================================================\r\n"
                .$item['what']."\r\n\r\n"
                .'Link:     '.$base.'/'.$item['screen']."/Index\r\n"
                .'API:      '.$item['api']."\r\n"
                ."Horario:  todos los días a las 22:00 (hora de Perú)\r\n"
                ."Rango:    ayer y hoy, un archivo por día ($code AAAA-MM-DD.xlsx, se reemplaza en cada corrida)\r\n"
                ."Variables (las de la pantalla, sin filtros = todo):\r\n";
            foreach ($item['body'] as $v => $val) {
                $out .= "  $v = ".($val === '{d}' ? 'el día (dd/mm/aaaa)' : json_encode($val, JSON_UNESCAPED_UNICODE))."\r\n";
            }
            $f = "$dir/LEEME--AUTOMATICO.txt";
            if (! is_file($f) || file_get_contents($f) !== $out) {
                file_put_contents($f, $out);
                $n++;
            }
        }

        return $n;
    }

    /** Run one report for a date range; returns the run row. Never throws: a failure is recorded on the run. */
    public static function run(int $cid, string $report, string $from, string $to, string $trigger = 'night', ?int $userId = null, ?callable $say = null): object
    {
        // One Jelaf import at a time (2026-11-27, "Actualizar todo"): two runs with the same Jelaf user get each other's file.
        // The night waits for a manual run to end; a manual run while another is going is refused (the caller says so).
        $lock = Cache::lock('jelaf_sync_run', 1800);
        $got = false;
        try {
            $got = in_array($trigger, ['night', 'hourly'], true) ? $lock->block($trigger === 'night' ? 900 : 300) : $lock->get();
        } catch (\Illuminate\Contracts\Cache\LockTimeoutException $e) {
            $got = false;
        }
        if (! $got) {
            $busy = DB::table('transport_jelaf_runs')->where('status', 'running')->orderByDesc('id')->first();
            $msg = __('Another Jelaf import is running (:r since :t). Try again in a few minutes.',
                ['r' => self::REPORTS[$busy->report ?? ''][0] ?? 'Jelaf', 't' => $busy ? substr((string) $busy->started_at, 11, 5) : '—']);
            abort_if(! in_array($trigger, ['night', 'hourly'], true), 409, $msg);

            return (object) ['status' => 'failed', 'files' => 0, 'rows' => 0, 'message' => $msg];
        }
        try {
            return self::runLocked($cid, $report, $from, $to, $trigger, $userId, $say);
        } finally {
            $lock->release();
        }
    }

    private static function runLocked(int $cid, string $report, string $from, string $to, string $trigger, ?int $userId, ?callable $say): object
    {
        $say ??= fn ($m) => null;
        self::organizeArchive();
        $id = DB::table('transport_jelaf_runs')->insertGetId(['company_id' => $cid, 'report' => $report, 'date_from' => $from, 'date_to' => $to,
            'trigger' => $trigger, 'status' => 'running', 'user_id' => $userId, 'started_at' => now()]);
        $done = function (string $status, int $files, int $rows, array $summary = [], ?string $msg = null) use ($id) {
            DB::table('transport_jelaf_runs')->where('id', $id)->update(['status' => $status, 'files' => $files, 'rows' => $rows,
                'summary' => json_encode($summary, JSON_UNESCAPED_UNICODE), 'message' => $msg, 'finished_at' => now()]);

            return DB::table('transport_jelaf_runs')->find($id);
        };
        try {
            // Jelaf Programación (2026-12-07): its own site and login, read only.
            if ($report === 'roster') {
                $prog = \App\Support\JelafProgClient::fromEnvFile();
                $prog->login();
                $rows = $prog->roster($from, $to);
                $dir = self::archiveDir(self::AUTO['roster']);
                @mkdir($dir, 0775, true);
                file_put_contents("$dir/RolDeSalidas $from"."_$to (bajado ".now()->format('Y-m-d').').json', json_encode($rows, JSON_UNESCAPED_UNICODE | JSON_PRETTY_PRINT));
                if (! $rows) {
                    return $done('nodata', 1, 0, [], 'Jelaf: no hay salidas en el período.');
                }
                $sum = self::importRoster($cid, $from, $to, $rows);
                $say("roster $from..$to: {$sum['departures']} departures (new {$sum['new']}, changed {$sum['changed']}, removed {$sum['removed']}), {$sum['no_driver']} without pilot");

                return $done('ok', 1, $sum['departures'], $sum);
            }
            if ($report === 'times') {
                $prog = \App\Support\JelafProgClient::fromEnvFile();
                $prog->login();
                $rows = $prog->travelTimes();
                if (! $rows) {
                    return $done('nodata', 0, 0, [], 'Jelaf: no hay tiempos.');
                }
                $sum = self::importTravelTimes($cid, $rows);
                $say("times: {$sum['routes']} routes (new {$sum['new']}, changed {$sum['changed']})");

                return $done('ok', 0, $sum['routes'], $sum);
            }
            $client = JelafClient::fromEnvFile();
            $client->login();
            if ($report === 'production') {
                $dir = self::archiveDir(self::AUTO['production']);
                $file = $dir.'/ProduccionParaBus '.$from.'_'.$to.' resumido F1 (bajado '.now()->format('Y-m-d').').xlsx';
                if (! $client->productionPerBus($from, $to, $file)) {
                    return $done('nodata', 0, 0, [], 'Jelaf: no hay datos en el período.');
                }
                $copy = storage_path('app/jelaf/'.basename($file));
                @mkdir(dirname($copy), 0775, true);
                copy($file, $copy);
                $imp = AuraSoftImport::run($cid, new UploadedFile($copy, basename($file), null, null, true), $userId);
                @unlink($copy);
                $say("production $from..$to: {$imp->rows_total} rows (new {$imp->rows_new}, changed {$imp->rows_updated}, same {$imp->rows_same})");

                return $done('ok', 1, (int) $imp->rows_total, ['import_id' => $imp->id, 'new' => $imp->rows_new, 'changed' => $imp->rows_updated,
                    'same' => $imp->rows_same, 'skipped' => $imp->rows_skipped]);
            }
            if ($report === 'boarding') {
                $files = $rows = 0;
                $sum = ['days' => 0, 'boarded' => 0, 'no_show' => 0, 'amount' => 0.0, 'departures' => 0];
                for ($d = strtotime($from); $d <= strtotime($to); $d += 86400) {
                    $day = date('Y-m-d', $d);
                    $res = self::boardingDay($client, $cid, $day, true);
                    $files += $res['files'];
                    $rows += $res['rows'];
                    foreach (['boarded', 'no_show', 'amount', 'departures'] as $k) {
                        $sum[$k] += $res[$k];
                    }
                    $sum['days']++;
                    $say("boarding $day: {$res['rows']} tickets, {$res['no_show']} not boarded");
                    if ($d < strtotime($to)) {
                        sleep(3);
                    }
                }
                $sum['amount'] = round($sum['amount'], 2);
                // The passengers follow the re-imported days (their tickets came back without the link).
                $p = TransportPassengers::rebuild($cid);
                $sum['tickets_linked'] = $p['tickets_linked'];
                $say("passengers: {$p['tickets_linked']} of {$p['tickets']} tickets linked, online sales {$p['online_linked']} of {$p['online']}");

                return $done($rows ? 'ok' : 'nodata', $files, $rows, $sum);
            }

            // The travellers' documents (2026-11-26): Pasajeros Frecuentes of the range (DNI, phone, email per ticket), one file.
            if ($report === 'passengers') {
                // The folder of what Murano downloads by itself ends in --AUTOMATICO (user, 2026-12-02), apart from the files people download by hand.
                $dir = self::archiveDir(self::AUTO['passengers']);
                $file = "$dir/PasajerosFrecuentes $from"."_$to (bajado ".now()->format('Y-m-d').').xlsx';
                if (! $client->frequentPassengers($from, $to, $file)) {
                    return $done('nodata', 0, 0, [], 'Jelaf: no hay datos en el período.');
                }
                $imp = TransportPassengers::importFrequentFile($cid, $file);
                $say("passengers $from..$to: {$imp['rows']} tickets with their document (new {$imp['new']})");

                return $done('ok', 1, $imp['rows'], $imp);
            }
            // The rest of Jelaf's menu (2026-12-09, user: "el máximo posible de información"): one file per report and day.
            // A report Jelaf refuses does not stop the others; each result goes in the run's summary.
            if ($report === 'catalog') {
                $files = 0;
                $rows = 0;
                $sum = [];
                $first = true;
                foreach (JelafCatalog::active() as $code => $item) {
                    if (self::$catalogOnly && ! in_array($code, self::$catalogOnly, true)) {
                        continue;
                    }
                    $dir = self::archiveDir(JelafCatalog::folder($code).'/'.self::SUB);
                    @mkdir($dir, 0775, true);
                    // Monthly ones (2026-12-15, GX29): the previous month in one call, only on the run that holds a day 1.
                    if (in_array($code, JelafCatalog::MONTHLY, true)) {
                        for ($d = strtotime($from); $d <= strtotime($to); $d += 86400) {
                            if (date('d', $d) !== '01' && ! self::$catalogOnly) {
                                continue;
                            }
                            $month = date('Y-m', strtotime(date('Y-m-01', $d).' -1 month'));
                            if (isset($sum[$code][$month])) {
                                continue;
                            }
                            $first || sleep(20);
                            $first = false;
                            try {
                                $n = $client->export($item['api'], JelafCatalog::monthBody($code, $month), "$dir/$code $month.xlsx");
                                $sum[$code][$month] = $n ? 'ok' : 'sin datos';
                                if ($n) {
                                    $files++;
                                    $lines = \App\Support\JelafCatalogImport::importFile(self::companyId(), $code, "$month-01", "$dir/$code $month.xlsx");
                                    $rows += $lines;
                                    $sum[$code][$month] .= " ($lines)";
                                }
                            } catch (\Throwable $e) {
                                $sum[$code][$month] = 'error: '.mb_substr($e->getMessage(), 0, 120);
                            }
                            $say("catalog $code $month: ".$sum[$code][$month]);
                        }

                        continue;
                    }
                    for ($d = strtotime($from); $d <= strtotime($to); $d += 86400) {
                        if (! $first) {
                            sleep(20);
                        }
                        $first = false;
                        $day = date('Y-m-d', $d);
                        try {
                            $n = $client->export($item['api'], JelafCatalog::body($code, $day), "$dir/$code $day.xlsx");
                            $sum[$code][$day] = $n ? 'ok' : 'sin datos';
                            $n && $files++;
                            // Boards Canales / Devoluciones (2026-12-10): each file goes into transport_jelaf_items.
                            if ($n) {
                                $lines = \App\Support\JelafCatalogImport::importFile(self::companyId(), $code, $day, "$dir/$code $day.xlsx");
                                $rows += $lines;
                                $sum[$code][$day] .= " ($lines)";
                            }
                        } catch (\Throwable $e) {
                            $sum[$code][$day] = 'error: '.mb_substr($e->getMessage(), 0, 120);
                        }
                        $say("catalog $code $day: ".$sum[$code][$day]);
                    }
                }

                return $done($files ? 'ok' : 'nodata', $files, $rows, $sum);
            }
            // Excesos, Liquidación de Unidades, Informes de Caja (2026-12-09, user: "automatiza todos los que faltan"): files only for now.
            if (in_array($report, ['excess', 'units', 'boxbook', 'cards'], true)) {
                $dir = self::archiveDir(self::AUTO[$report]);
                @mkdir($dir, 0775, true);
                $stamp = ' (bajado '.now()->format('Y-m-d').').xlsx';
                $calls = [];
                if ($report === 'boxbook') {
                    for ($d = strtotime($from); $d <= strtotime($to); $d += 86400) {
                        $dmy = date('d/m/Y', $d);
                        $req = ['CODI_EMPRESA' => 1, 'EMPRESA' => '', 'CODI_OFICINA' => 0, 'OFICINA' => '', 'CODI_PTOVENTA' => 0, 'PTOVENTA' => '', 'CODI_USUARIO' => 0, 'USUARIO' => '',
                            'FECH_INICIO' => $dmy, 'FECH_FIN' => $dmy, 'CODI_GASTO' => '', 'CODI_BUS' => '', 'ChkAnulBoletos' => false, 'RDtipoRPT' => '3', 'RDFormato' => 'F1', 'ChkIncluyeDepositoen' => false];
                        $calls[] = ['ReporteInfoCajaGastosIngresos/ReporteInformeIngresosListExcel', $req + ['RDRPT' => '2'], 'Ingresos_Caja '.date('Y-m-d', $d).$stamp];
                        $calls[] = ['ReporteInfoCajaGastosIngresos/ReporteInformeGastosListExcel', $req + ['RDRPT' => '1'], 'Gastos_Caja '.date('Y-m-d', $d).$stamp];
                    }
                } else {
                    for ($d = \Illuminate\Support\Carbon::parse($from); $d->lte(\Illuminate\Support\Carbon::parse($to)); $d->addDays(7)) {
                        $e = $d->copy()->addDays(6)->min(\Illuminate\Support\Carbon::parse($to));
                        $span = $d->toDateString().'_'.$e->toDateString();
                        if ($report === 'cards') {
                            foreach (['1' => ['ReporteTarjetaCreditoPasa', 'Pasajes'], '2' => ['ReporteTarjetaCreditoEnco', 'Encomiendas'], '3' => ['ReporteTarjetaCreditoExcesos', 'Exceso']] as $rd => [$api, $label]) {
                                $calls[] = ["ReporteTarjetaCredVentayEnco/$api", ['CODI_EMPRESA' => 1, 'EMPRESA' => '', 'CODI_OFICINA' => 0, 'OFICINA' => '', 'CODI_PTOVENTA' => 0, 'PTOVENTA' => '',
                                    'CODI_RUTA' => 0, 'RUTA' => '', 'CODI_USUARIO' => 0, 'USUARIO' => '', 'FECH_INICIO' => $d->format('d/m/Y'), 'FECH_FIN' => $e->format('d/m/Y'), 'CODI_TARJETA' => '',
                                    'CODI_BANCO' => '', 'TIPO_PAGO' => $rd === '1' ? '12' : '', 'ST' => $rd === '1' ? 'T' : '', 'SERIE' => '', 'NUMERO' => '', 'RDRPT' => (string) $rd, 'agrupado' => 'false'],
                                    "Tarjetas $label $span$stamp"];
                            }
                        } elseif ($report === 'excess') {
                            $calls[] = ['ReporteLiqDetExcesos/get-reporte-liquidacionDE-excel-list', ['sucursal' => 0, 'empresa' => 0, 'usuario' => 0, 'Pventa' => 0, 'tipoDocumento' => '',
                                'fecha' => $d->format('d/m/Y'), 'fecha1' => $e->format('d/m/Y'), 'razonsocial' => 'TODOS'], "Excesos $span$stamp"];
                        } else {
                            // Only POR BOLETO since 2026-12-15: the summary and the detail are its sums (Liquidación por bus adds them up).
                            foreach (['3' => 'POR BOLETO'] as $tip => $label) {
                                $calls[] = ['LiqUnidades/liquidacion-unidades-list-excel', ['Emp_Idx' => '1', 'Org_Und' => '', 'PVt_Idx' => '', 'Des_Idx' => '', 'Pro_Idx' => '', 'Und_Idx' => '',
                                    'Usr_Idx' => '', 'Tip_Flt' => '0', 'Tip_Rpt' => (string) $tip, 'Fec_Ini' => $d->format('d/m/Y'), 'Fec_Fin' => $e->format('d/m/Y'), 'Origen_Desc' => '',
                                    'PuntoVenta_Desc' => '', 'Destino_Desc' => '', 'Tipo' => '1', 'Empresa_Desc' => '', 'opcion' => (string) $tip, 'ExcluirOrg_Idx' => []], "LiquidacionUnidades $label $span$stamp"];
                            }
                        }
                    }
                }
                $files = $rows = 0;
                foreach ($calls as $i => [$api, $payload, $name]) {
                    $client->export($api, $payload, "$dir/$name") && $files++;
                    // Loaded for the boards since 2026-12-15 (Caja, Liquidación por bus).
                    $lines = is_file("$dir/$name") ? max(0, \App\Support\JelafExtraImport::importPath($cid, "$dir/$name")) : 0;
                    $rows += $lines;
                    $say("$report $name: ".(is_file("$dir/$name") ? "saved ($lines)" : 'none'));
                    if ($i < count($calls) - 1) {
                        sleep(20);
                    }
                }

                return $done($files ? 'ok' : 'nodata', $files, $rows);
            }
            // Boletos Postergados (2026-12-09, user: G13): one file per day of postponement, file only for now.
            if ($report === 'postponed') {
                $dir = self::archiveDir(self::AUTO['postponed']);
                @mkdir($dir, 0775, true);
                $files = $rows = 0;
                for ($d = strtotime($from); $d <= strtotime($to); $d += 86400) {
                    $day = date('Y-m-d', $d);
                    $file = "$dir/Postergados $day.xlsx";
                    $client->export('BoletosPostergados/boletos-postergados-list-excel', ['Emp_Idx' => '1', 'Suc_Idx' => '', 'PVt_Idx' => '', 'Usr_Idx' => '',
                        'Fec_Ini' => date('d/m/Y', $d), 'Fec_Fin' => date('d/m/Y', $d)], $file) && $files++;
                    $rows += is_file($file) ? max(0, \App\Support\JelafExtraImport::importPath($cid, $file)) : 0;
                    $say("postponed $day: ".(is_file($file) ? 'saved' : 'none'));
                    if ($d < strtotime($to)) {
                        sleep(20);
                    }
                }

                return $done($files ? 'ok' : 'nodata', $files, $rows);
            }
            // Ventas Web (2026-12-09, user: "empecemos el 02"): every online ticket by sale date, 7 days per call, file only for now.
            if ($report === 'web') {
                $dir = self::archiveDir(self::AUTO['web']);
                @mkdir($dir, 0775, true);
                $files = $rows = 0;
                for ($d = \Illuminate\Support\Carbon::parse($from); $d->lte(\Illuminate\Support\Carbon::parse($to)); $d->addDays(7)) {
                    $e = $d->copy()->addDays(6)->min(\Illuminate\Support\Carbon::parse($to));
                    $file = "$dir/VentasWeb {$d->toDateString()}_{$e->toDateString()} (bajado ".now()->format('Y-m-d').').xlsx';
                    $client->export('ReporteVentasWeb/ventas-web-excel', ['RD_VENTA_WEB' => '1', 'CODI_EMPRESA' => 0, 'EMPRESA' => '', 'COD_SUC' => 0, 'SUCURSAL' => '',
                        'COD_PVENTA' => 0, 'PUNTO_VENTA' => '', 'COD_USER' => 0, 'USUARIO' => '', 'RD_FECHA' => '0', 'FECHA_VENTA_INI' => $d->format('d/m/Y'),
                        'FECHA_VENTA_FIN' => $e->format('d/m/Y'), 'COD_ORIGEN' => 0, 'ORIGEN' => '', 'COD_DEST' => 0, 'DESTINO' => '', 'FECHA_VIAJE_INI' => '01/01/1900',
                        'FECHA_VIAJE_FIN' => '01/01/1900', 'AGENCIA' => '', 'CHK_ANUL' => true, 'CHK_ACTIVO' => true, 'CHK_FECHA_ABIERTA' => true, 'CHK_ORDEMITIDA' => true], $file) && $files++;
                    $rows += is_file($file) ? max(0, \App\Support\JelafExtraImport::importPath($cid, $file)) : 0;
                    $say("web {$d->toDateString()}..{$e->toDateString()}: ".(is_file($file) ? 'saved' : 'no file'));
                    if ($e->lt(\Illuminate\Support\Carbon::parse($to))) {
                        sleep(20);
                    }
                }

                return $done($files ? 'ok' : 'nodata', $files, $rows);
            }
            // Caja (2026-12-09): Punto de Venta y Sucursal + Documentos Anulados of each sale day, one call each.
            if ($report === 'cash') {
                $dir = self::archiveDir(self::AUTO['cash']);
                $files = $rows = 0;
                $sum = ['days' => 0, 'sales' => 0.0, 'cancelled' => 0];
                for ($d = strtotime($from); $d <= strtotime($to); $d += 86400) {
                    $day = date('Y-m-d', $d);
                    $res = self::cashDay($client, $cid, $day, $dir);
                    $files += $res['files'];
                    $rows += $res['rows'];
                    $sum['sales'] += $res['sales'];
                    $sum['cancelled'] += $res['cancelled'];
                    $sum['days']++;
                    $say("cash $day: S/ ".number_format($res['sales'], 2)." sold in {$res['points']} points, {$res['cancelled']} cancelled");
                    if ($d < strtotime($to)) {
                        sleep(20);
                    }
                }
                $sum['sales'] = round($sum['sales'], 2);

                return $done($rows ? 'ok' : 'nodata', $files, $rows, $sum);
            }
            // Seats sold ahead (2026-11-26, the Programación board): the Detalle of the next days, what is sold so far.
            if ($report === 'ahead') {
                $dir = self::archiveDir(self::AUTO['detail']);
                $files = $rows = 0;
                $sum = ['days' => 0, 'tickets' => 0, 'departures' => 0];
                for ($d = strtotime($from); $d <= strtotime($to); $d += 86400) {
                    $day = date('Y-m-d', $d);
                    $file = "$dir/ControlEmbarqueDetalle_NombrePasajero-$day.xlsx";
                    [$got, $res] = self::detalleDay($client, $cid, $day, $file, $say);
                    $files += $got;
                    $rows += $res['rows'];
                    $sum['tickets'] += $res['rows'];
                    $sum['departures'] += $res['departures'];
                    $sum['days']++;
                    $say("ahead $day: {$res['rows']} tickets sold so far on {$res['departures']} departures");
                    if ($d < strtotime($to)) {
                        sleep(3);
                    }
                }
                Cache::forget("transport_programming_curve_$cid");

                return $done($rows ? 'ok' : 'nodata', $files, $rows, $sum);
            }

            return $done('failed', 0, 0, [], "Unknown report $report");
        } catch (Throwable $e) {
            report($e);

            return $done('failed', 0, 0, [], mb_substr($e->getMessage(), 0, 500));
        }
    }

    /**
     * Rol de salidas into transport_jelaf_roster (2026-12-07): one row per Jelaf programación, updated in place; a departure of
     * the range that Jelaf no longer lists (cancelled) is removed. "NINGUNO" / "00000" = nobody assigned (null).
     */
    public static function importRoster(int $cid, string $from, string $to, array $rows): array
    {
        $who = fn ($code, $name) => (trim((string) $code) === '' || trim((string) $code) === '00000' || str_starts_with(trim((string) $name), 'NINGUNO')) ? null : trim((string) $name);
        $code = fn ($c) => (trim((string) $c) === '' || trim((string) $c) === '00000') ? null : trim((string) $c);
        $s = fn ($v, $n) => ($v = trim((string) $v)) === '' ? null : mb_substr($v, 0, $n);
        $sum = ['departures' => 0, 'new' => 0, 'changed' => 0, 'same' => 0, 'removed' => 0, 'no_driver' => 0, 'no_hostess' => 0, 'buses' => 0];
        $seen = [];
        $buses = [];
        $now = now();
        DB::transaction(function () use ($cid, $from, $to, $rows, $who, $code, $s, &$sum, &$seen, &$buses, $now) {
            $old = DB::table('transport_jelaf_roster')->where('company_id', $cid)->whereBetween('travel_date', [$from, $to])->get()->keyBy('programacion');
            foreach ($rows as $r) {
                $prog = (int) ($r['CODI_PROGRAMACION'] ?? 0);
                $date = self::dmy($r['FECHA'] ?? null);
                if (! $prog || ! $date || isset($seen[$prog])) {
                    continue;
                }
                $seen[$prog] = true;
                $driver = $who($r['CODI_CHOFER'] ?? null, $r['CHOFER'] ?? null);
                $hostess = $who($r['CODI_TERRAMOZA'] ?? null, $r['TERRAMOZA'] ?? null);
                $copilot = $who($r['CODI_COPILOTO'] ?? null, $r['COPILOTO'] ?? null);
                $copilot2 = $who($r['CODI_COPILOTO2'] ?? null, $r['COPILOTO2'] ?? null);
                $row = ['travel_date' => $date, 'travel_time' => self::hm($r['HORA'] ?? null), 'workshop_time' => self::hm($r['TALLER'] ?? null),
                    'jelaf_company' => (int) ($r['CODI_EMPRESA'] ?? 0) ?: null, 'origin' => $s($r['SUCURSAL'] ?? '', 60), 'destination' => $s($r['RUTA'] ?? '', 60),
                    'point_of_sale' => $s($r['PTOVENTA'] ?? '', 60), 'service' => $s($r['SERVICIO'] ?? '', 40),
                    'bus_code' => $code($r['CODI_BUS'] ?? null), 'bus_internal' => $code($r['CODIGO_INTERNO'] ?? null), 'plate' => $s($r['PLACA'] ?? '', 12),
                    'driver_code' => $driver ? $code($r['CODI_CHOFER']) : null, 'driver' => $driver ? mb_substr($driver, 0, 120) : null,
                    'driver_license' => $driver ? $s($r['CHOFER_LIC'] ?? '', 20) : null,
                    'copilot_code' => $copilot ? $code($r['CODI_COPILOTO']) : null, 'copilot' => $copilot ? mb_substr($copilot, 0, 120) : null,
                    'copilot_license' => $copilot ? $s($r['COPILOTO_LIC'] ?? '', 20) : null,
                    'copilot2_code' => $copilot2 ? $code($r['CODI_COPILOTO2']) : null, 'copilot2' => $copilot2 ? mb_substr($copilot2, 0, 120) : null,
                    'hostess_code' => $hostess ? $code($r['CODI_TERRAMOZA']) : null, 'hostess' => $hostess ? mb_substr($hostess, 0, 120) : null];
                $sum['departures']++;
                $sum['no_driver'] += $driver ? 0 : 1;
                $sum['no_hostess'] += $hostess ? 0 : 1;
                if ($row['plate']) {
                    $buses[$row['plate']] = true;
                }
                $prev = $old[$prog] ?? null;
                if (! $prev) {
                    DB::table('transport_jelaf_roster')->insert($row + ['company_id' => $cid, 'programacion' => $prog, 'created_at' => $now, 'updated_at' => $now]);
                    $sum['new']++;
                } elseif (array_diff_assoc(array_map('strval', $row), array_map('strval', array_intersect_key((array) $prev, $row)))) {
                    DB::table('transport_jelaf_roster')->where('id', $prev->id)->update($row + ['updated_at' => $now]);
                    $sum['changed']++;
                } else {
                    $sum['same']++;
                }
            }
            $gone = $old->keys()->diff(array_keys($seen))->all();
            if ($gone) {
                $sum['removed'] = DB::table('transport_jelaf_roster')->where('company_id', $cid)->whereIn('programacion', $gone)->delete();
            }
        });
        $sum['buses'] = count($buses);

        return $sum;
    }

    /** Tiempos entre oficinas into transport_jelaf_travel_times, by Jelaf's code; "14:00" = 840 minutes. */
    public static function importTravelTimes(int $cid, array $rows): array
    {
        $sum = ['routes' => 0, 'new' => 0, 'changed' => 0, 'same' => 0];
        $now = now();
        foreach ($rows as $r) {
            $code = trim((string) ($r['Codi_tiempo'] ?? ''));
            if ($code === '') {
                continue;
            }
            $min = preg_match('/^(\d{1,3}):(\d{2})/', trim((string) ($r['Tiempo'] ?? '')), $m) ? (int) $m[1] * 60 + (int) $m[2] : null;
            $row = ['origin' => mb_substr(trim((string) ($r['Origen'] ?? '')), 0, 60) ?: null, 'destination' => mb_substr(trim((string) ($r['Destino'] ?? '')), 0, 60) ?: null,
                'service' => mb_substr(trim((string) ($r['Servicio'] ?? '')), 0, 40) ?: null, 'minutes' => $min];
            $prev = DB::table('transport_jelaf_travel_times')->where('company_id', $cid)->where('jelaf_code', $code)->first();
            $sum['routes']++;
            if (! $prev) {
                DB::table('transport_jelaf_travel_times')->insert($row + ['company_id' => $cid, 'jelaf_code' => $code, 'created_at' => $now, 'updated_at' => $now]);
                $sum['new']++;
            } elseif (array_diff_assoc(array_map('strval', $row), array_map('strval', array_intersect_key((array) $prev, $row)))) {
                DB::table('transport_jelaf_travel_times')->where('id', $prev->id)->update($row + ['updated_at' => $now]);
                $sum['changed']++;
            } else {
                $sum['same']++;
            }
        }

        return $sum;
    }

    /** Download (always again: a recent day changes) both Control de Embarque files of a day and import the Detalle. */
    public static function boardingDay(JelafClient $client, int $cid, string $day, bool $fresh): array
    {
        $dirR = self::archiveDir(self::AUTO['summary']);
        $dirD = self::archiveDir(self::AUTO['detail']);
        $fileR = "$dirR/ControlEmbarqueResumen_PuntoEmbarque-$day.xlsx";
        $fileD = "$dirD/ControlEmbarqueDetalle_NombrePasajero-$day.xlsx";
        $files = 0;
        if ($fresh || ! is_file($fileR)) {
            $client->boarding('resumen', $day, $fileR) && $files++;
            sleep(2);
        }
        if (! $fresh && is_file($fileD)) {
            return ['files' => $files] + self::importBoardingFile($cid, $fileD, $day);
        }
        [$got, $res] = self::detalleDay($client, $cid, $day, $fileD);

        return ['files' => $files + $got] + $res + ['boarded' => 0, 'no_show' => 0, 'amount' => 0.0];
    }

    /**
     * Download a day's Detalle and import it; when Jelaf hands the file of another day (another import with the same user at
     * the same time), wait and ask again once; still wrong = that day is left as it was. Returns [files downloaded, result].
     */
    private static function detalleDay(JelafClient $client, int $cid, string $day, string $file, ?callable $say = null): array
    {
        $empty = ['rows' => 0, 'departures' => 0];
        for ($try = 1; $try <= 2; $try++) {
            $got = $client->boarding('detalle', $day, $file) ? 1 : 0;
            if (! is_file($file)) {
                return [$got, $empty];
            }
            try {
                return [$got, self::importBoardingFile($cid, $file, $day)];
            } catch (\RuntimeException $e) {
                $say && $say("$day: ".$e->getMessage().($try === 1 ? ' Asking again.' : ' Day left as it was.'));
                $try === 1 && sleep(8);
            }
        }

        return [0, $empty];
    }

    /**
     * One sale day of Caja (2026-12-09): Reporte por Punto de Venta y Sucursal (pasajes + encomiendas + excesos + caja, all
     * payment kinds) and Documentos Anulados (pasajes), both of empresa GUIAME (1). The day's rows of each kind are
     * replaced only when its file came and parsed.
     */
    private static function cashDay(JelafClient $client, int $cid, string $day, string $dir): array
    {
        $dmy = date('d/m/Y', strtotime($day));
        $out = ['files' => 0, 'rows' => 0, 'sales' => 0.0, 'points' => 0, 'cancelled' => 0];
        $file = "$dir/PuntoVenta $day.xlsx";
        if ($client->export('ReportePtoVentaySucursal/ReportePtoVentaySucursalExcel', ['Codi_empresa' => 1, 'suc' => 0, 'ptventa' => 0, 'fechaI' => $dmy, 'fechaF' => $dmy,
            'tipoPago' => '', 'ChkPasajes' => true, 'ChkEncomiendas' => true, 'ChkExcesos' => true, 'ChkCaja' => true], $file)) {
            $out['files']++;
            $res = self::importPointFile($cid, $day, $file);
            $out['rows'] += $res['rows'];
            $out['points'] = $res['rows'];
            $out['sales'] = $res['sales'];
        }
        sleep(20);

        return self::cancelDay($client, $cid, $day, $dir, $dmy, $out);
    }

    /** Punto de Venta y Sucursal file of one day -> transport_jelaf_cash 'point' rows (replaced). Also to re-read saved files. */
    public static function importPointFile(int $cid, string $day, string $file): array
    {
        $num = fn ($v) => (float) str_replace(',', '', (string) $v);
        $now = now();
        $out = ['rows' => 0, 'sales' => 0.0];
        if (is_file($file)) {
            $sheet = IOFactory::load($file)->getActiveSheet()->toArray(null, false, true, false);
            $map = null;
            $ins = [];
            foreach ($sheet as $r) {
                $c = array_map(fn ($x) => trim((string) $x), $r);
                if ($map === null) {
                    if (($c[0] ?? '') === 'SUCURSAL' && ($c[1] ?? '') === 'PUNTO DE VENTA') {
                        // The columns change every day: only the cards used that day appear (2026-12-09). Read the header by
                        // name, in blocks: pasajes up to TOTAL PASAJES, encomiendas up to TOTAL ENCO, excesos up to TOTAL EXC.
                        $map = ['cash' => [], 'yape' => [], 'later' => [], 'total' => [], 'n' => null, 'in' => null, 'out' => null, 'all' => null];
                        foreach ($c as $i => $name) {
                            $u = strtoupper($name);
                            if ($u === 'TOT. BOLETOS') {
                                $map['n'] = $i;
                            } elseif (in_array($u, ['TOTAL PASAJES', 'TOTAL ENCO', 'TOTAL EXC'], true)) {
                                $map['total'][$u] = $i;
                            } elseif ($u === 'CONTADO') {
                                $map['cash'][] = $i;
                            } elseif (str_contains($u, 'YAPE')) {
                                $map['yape'][] = $i;
                            } elseif ($u === 'POR PAGAR') {
                                $map['later'][] = $i;
                            } elseif ($u === 'INGRESO') {
                                $map['in'] = $i;
                            } elseif ($u === 'EGRESO') {
                                $map['out'] = $i;
                            } elseif ($u === 'TOTAL GENERAL') {
                                $map['all'] = $i;
                            }
                        }
                    }
                    continue;
                }
                if (! preg_match('#^\d{2}/\d{2}/\d{4}$#', $c[2] ?? '')) {
                    continue;   // the SUCURSAL: headers and the TOTAL lines
                }
                $v = fn (?int $i) => $i === null ? 0.0 : $num($c[$i] ?? 0);
                $sum = fn (array $idx) => array_sum(array_map($v, $idx));
                $tickets = $v($map['total']['TOTAL PASAJES'] ?? null);
                $parcels = $v($map['total']['TOTAL ENCO'] ?? null);
                $excess = $v($map['total']['TOTAL EXC'] ?? null);
                $sales = $tickets + $parcels + $excess;
                // Counter sales (channel AURA SOFT): cash and Yape as the report gives them, cards = the rest, so they add up
                // to the sale. Online channels (web, RedBus...) repeat their total in CONTADO and a card column: all online.
                $counter = strtoupper($c[3]) === 'AURA SOFT';
                $later = $sum($map['later']);
                $cash = $counter ? min($sum($map['cash']), $sales) : 0.0;
                $yape = $counter ? min($sum($map['yape']), max(0, $sales - $cash)) : 0.0;
                $row = ['company_id' => $cid, 'day' => $day, 'kind' => 'point', 'branch' => mb_substr($c[0], 0, 60), 'point' => mb_substr($c[1], 0, 60),
                    'channel' => mb_substr($c[3], 0, 30), 'tickets_n' => (int) $v($map['n']),
                    'tickets' => $tickets, 'parcels' => $parcels, 'excess' => $excess,
                    'cash' => $cash, 'yape' => $yape, 'cards' => $counter ? max(0, $sales - $cash - $yape - $later) : 0.0,
                    'pay_later' => $later, 'cash_in' => $v($map['in']), 'cash_out' => $v($map['out']), 'amount' => $v($map['all']), 'created_at' => $now];
                $ins[] = $row;
                $out['sales'] += $row['tickets'] + $row['parcels'] + $row['excess'];
            }
            if ($map !== null) {
                DB::transaction(function () use ($cid, $day, $ins) {
                    DB::table('transport_jelaf_cash')->where('company_id', $cid)->where('day', $day)->where('kind', 'point')->delete();
                    $ins && DB::table('transport_jelaf_cash')->insert($ins);
                });
                $out['rows'] = count($ins);
            }
        }

        return $out;
    }

    private static function cancelDay(JelafClient $client, int $cid, string $day, string $dir, string $dmy, array $out): array
    {
        $num = fn ($v) => (float) str_replace(',', '', (string) $v);
        $now = now();
        @mkdir(self::archiveDir(self::AUTO['cancel']), 0775, true);
        $file = self::archiveDir(self::AUTO['cancel']).'/'."Anulados $day.xlsx";
        $got = $client->export('ReporteDocumentosAnulados/boletos-anulados-excel', ['Emp_Idx' => '1', 'Suc_Idx' => '', 'PVt_Idx' => '', 'Des_Idx' => '', 'Usr_Idx' => '',
            'Flg_Crd' => '1', 'Flg_Pss' => '1', 'Fec_Ini' => $dmy, 'Fec_Fin' => $dmy, 'RDRPT' => '1'], $file);
        $ins = [];
        $ok = $got === 0;   // 0 = Jelaf says there is nothing: the day has no cancellations
        if ($got) {
            $out['files']++;
            $sheet = IOFactory::load($file)->getActiveSheet()->toArray(null, false, true, false);
            $h = null;
            foreach ($sheet as $r) {
                $c = array_map(fn ($x) => trim((string) $x), $r);
                if ($h === null) {
                    if (in_array('BOLETO', $c, true) && in_array('PUNTO VENTA', $c, true)) {
                        $h = array_flip($c);
                        $ok = true;
                    }
                    continue;
                }
                if (($c[$h['BOLETO']] ?? '') === '' || ! preg_match('#^\w+-\d+#', $c[$h['BOLETO']])) {
                    continue;
                }
                // The amount is the last filled cell of the row.
                $filled = array_values(array_filter($c, 'strlen'));
                $ins[] = ['company_id' => $cid, 'day' => $day, 'kind' => 'cancel', 'point' => mb_substr($c[$h['PUNTO VENTA']] ?? '', 0, 60),
                    'cashier' => mb_substr($c[$h['USUARIO']] ?? '', 0, 80), 'doc' => mb_substr($c[$h['BOLETO']], 0, 30),
                    'amount' => $num(end($filled)), 'created_at' => $now];
            }
        }
        if ($ok) {
            DB::transaction(function () use ($cid, $day, $ins) {
                DB::table('transport_jelaf_cash')->where('company_id', $cid)->where('day', $day)->where('kind', 'cancel')->delete();
                $ins && DB::table('transport_jelaf_cash')->insert($ins);
            });
            $out['rows'] += count($ins);
            $out['cancelled'] = count($ins);
        }

        return $out;
    }

    private static function plateKey(?string $p): string
    {
        return strtoupper(preg_replace('/[^A-Za-z0-9]/', '', (string) $p));
    }

    private static function dmy(?string $d): ?string
    {
        return preg_match('#^(\d{2})/(\d{2})/(\d{4})$#', trim((string) $d), $m) ? "$m[3]-$m[2]-$m[1]" : null;
    }

    private static function hm(?string $t): ?string
    {
        $t = strtoupper(trim((string) $t));
        if (! preg_match('/^(\d{1,2}):(\d{2})(?::(\d{2}))?\s*(AM|PM)?$/', $t, $m)) {
            return null;
        }
        $h = (int) $m[1];
        if (($m[4] ?? '') === 'PM' && $h < 12) {
            $h += 12;
        } elseif (($m[4] ?? '') === 'AM' && $h === 12) {
            $h = 0;
        }

        return sprintf('%02d:%02d:%02d', $h, (int) $m[2], (int) ($m[3] ?? 0));
    }

    /** Import one "Control de Embarque - Detallado" file: replaces that travel day. */
    public static function importBoardingFile(int $cid, string $file, string $day): array
    {
        // Free the workbook at once: a year of files in one run ran out of memory (2026-11-26).
        $book = IOFactory::createReaderForFile($file)->setReadDataOnly(true)->load($file);
        $rows = $book->getActiveSheet()->toArray(null, false, true, false);
        $book->disconnectWorksheets();
        unset($book);
        gc_collect_cycles();
        // The file must be the day asked for (2026-11-26: two imports with the same Jelaf user at once got each other's file;
        // the "27-11" one held 03-12): otherwise nothing of that day is touched.
        foreach (array_slice($rows, 0, 12) as $r) {
            $line = implode(' ', array_map(fn ($x) => (string) $x, $r));
            if (preg_match('#DEL:\s*(\d{2}/\d{2}/\d{4})#', $line, $m)) {
                if (self::dmy($m[1]) !== $day) {
                    throw new \RuntimeException("Jelaf gave the file of {$m[1]} instead of $day.");
                }
                break;
            }
        }
        $h = null;
        $out = [];
        $plates = DB::table('vehicles')->where('company_id', $cid)->whereNull('deleted_at')->get(['id', 'plate_number'])
            ->mapWithKeys(fn ($v) => [self::plateKey($v->plate_number) => $v->id]);
        foreach ($rows as $r) {
            $c = array_map(fn ($x) => $x === null ? '' : trim((string) $x), $r);
            if ($h === null) {
                if (in_array('PROGRAMACION', $c, true) && in_array('BOLETO', $c, true)) {
                    $h = array_flip($c);
                }
                continue;
            }
            if (! is_numeric($c[$h['ITEM'] ?? 0] ?? '') || ($c[$h['BOLETO']] ?? '') === '') {
                continue;
            }
            $g = fn ($k) => $c[$h[$k] ?? -1] ?? '';
            $sold = self::dmy($g('FECHA VTA'));
            $soldT = self::hm($g('HORA VTA'));
            $out[] = [
                'company_id' => $cid, 'travel_date' => self::dmy($g('FECHA')) ?: $day, 'programacion' => (int) $g('PROGRAMACION') ?: null,
                'departure_time' => self::hm($g('HORA')), 'origin' => mb_substr($g('ORIGEN'), 0, 40), 'destination' => mb_substr($g('DESTINO'), 0, 40),
                'plate' => mb_substr($g('PLACA'), 0, 20), 'vehicle_id' => $plates[self::plateKey($g('PLACA'))] ?? null, 'trip_id' => null,
                'seat' => mb_substr($g('ASIENTO'), 0, 10), 'passenger' => mb_substr($g('PASAJERO'), 0, 150),
                'name_key' => AuraSoftPassengers::nameKey($g('PASAJERO')), 'seller' => mb_substr($g('USUARIO'), 0, 80),
                'pax_origin' => mb_substr($g('ORIG.PASAJ'), 0, 40), 'pax_destination' => mb_substr($g('DEST.PASAJ'), 0, 40),
                'sold_at' => $sold ? $sold.' '.($soldT ?: '00:00:00') : null, 'ticket' => mb_substr($g('BOLETO'), 0, 30),
                'amount' => (float) str_replace(',', '', $g('MONTO')), 'boarded' => strtoupper($g('EMBARCO')) !== 'NO',
                'manifest' => mb_substr($g('MANIFIESTO'), 0, 30), 'boarding_point' => mb_substr($g('EMBARQUE'), 0, 40),
                'alighting_point' => mb_substr($g('DESEMBARQUE'), 0, 40), 'created_at' => now(),
            ];
        }
        // The Murano departure: same bus, within 90 minutes of the programmed time.
        $trips = DB::table('transport_trips')->where('company_id', $cid)->whereNull('deleted_at')->whereDate('departure_at', $day)->get(['id', 'vehicle_id', 'departure_at']);
        foreach ($out as &$o) {
            if ($o['vehicle_id'] && $o['departure_time']) {
                $at = strtotime($day.' '.$o['departure_time']);
                $best = $trips->where('vehicle_id', $o['vehicle_id'])->sortBy(fn ($t) => abs(strtotime($t->departure_at) - $at))->first();
                if ($best && abs(strtotime($best->departure_at) - $at) <= 5400) {
                    $o['trip_id'] = $best->id;
                }
            }
        }
        unset($o);
        DB::transaction(function () use ($cid, $day, $out) {
            DB::table('transport_boardings')->where('company_id', $cid)->where('travel_date', $day)->delete();
            foreach (array_chunk($out, 500) as $chunk) {
                DB::table('transport_boardings')->insert($chunk);
            }
        });
        $c = collect($out);

        return ['rows' => $c->count(), 'boarded' => $c->where('boarded', true)->count(), 'no_show' => $c->where('boarded', false)->count(),
            'amount' => round($c->sum('amount'), 2), 'departures' => $c->pluck('programacion')->unique()->count()];
    }
}
