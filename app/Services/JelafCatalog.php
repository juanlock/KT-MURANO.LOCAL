<?php

namespace App\Services;

/**
 * Removed 2026-12-10 as repeating data we already have: G11 (=G10), G14 (in G10), G16 / G20 (in G21 + GX24), G19 (G01 + GX34),
 * GX04 (R1 / R2), GX25 (GX24), GX26 (R2). Also not needed (user, same day): GX05, GX10, GX27, GX31.
 * Every other report of Jelaf's Reporte Gerencial menu (user, 2026-12-09: "sacar de ese sistema el máximo posible de
 * información para nuestro tablero"), downloaded day by day at 06, 10, 14, 18 and 22 (Lima) by JelafSync's 'catalog' run.
 * The request of each one was read from the screen's own JavaScript; {d} = the day (dd/mm/yyyy). Folder = the number the
 * user sees in his menu (his profile hides some: those get GX + Jelaf's own number). Files only for now; each report gets
 * its importer / panel when it is put to use.
 */
class JelafCatalog
{
    public const ITEMS = [
        'G07' => ['folder' => 'G07 Pasajeros en Fecha Abierta', 'screen' => 'ReportePasajerosEnFechaAbierta', 'api' => 'ReportePasajerosEnFechaAbierta/pasajeros-fechaAbierta-excel',
            'what' => 'Boletos vendidos con fecha abierta (sin fecha de viaje): cliente, destino, importe, punto de venta y cajero.',
            'body' => ['Emp_Idx' => '1', 'Suc_Idx' => '', 'PVt_Idx' => '', 'Des_Idx' => '', 'Usr_Idx' => '', 'Fec_Ini' => '{d}', 'Fec_Fin' => '{d}', 'Formato' => 'Formato1', 'tipoOperacion' => '']],
        'G08' => ['folder' => 'G08 Reporte Consolidado Pasajes', 'screen' => 'ReporteConsolidadoPasajes', 'api' => 'ReporteConsolidadoPasajes/ReporteConsolidadoPasajesExcel',
            'what' => 'Pasajes del día consolidados por oficina, punto de venta y cajero.',
            'body' => ['fechaI' => '{d}', 'fechaF' => '{d}', 'empresa' => '', 'Codi_empresa' => 0, 'suc' => 0, 'ptventa' => 0, 'cajero' => 0, 'impresion' => 0]],
        'G10' => ['folder' => 'G10 Conciliacion Dctos Por Cobrar', 'screen' => 'ConciliacionDctosPorCobrar', 'api' => 'ConciliacionDctosPorCobrar/ReporteEXCEL_Resumido',
            'what' => 'Encomiendas y documentos por cobrar (pago en destino / crédito): emitidos, cobrados y pendientes.',
            'body' => ['cod_empresa' => 0, 'cod_sucursal' => 0, 'cod_ptoventa' => 0, 'cod_destino' => 0, 'fecha_inicio' => '{d}', 'fecha_fin' => '{d}', 'tipo_doc' => '', 'nro_doc' => '', 'nom' => '',
                'flag_documento' => '', 'tipo_comprobante' => '', 'estado' => '', 'tipo' => '', 'formato' => 'f1', 'Empresa' => '', 'CONSIGNADO' => true, 'REMITENTE' => false, 'Ruc' => '',
                'Origen' => 'TODOS', 'Destino' => 'TODOS', 'chkExcesos' => false, 'TipoImpresion' => '6']],
        'G12' => ['folder' => 'G12 Reporte Nota de Credito', 'screen' => 'ReporteNotaCredito', 'api' => 'ReporteNotaCredito/Reporte_NotaCreditoCompletoURL',
            'what' => 'Notas de crédito emitidas (devoluciones): documento, cliente, importe y motivo.',
            'body' => ['empresaNom' => '', 'empresa' => 0, 'sucursal' => 0, 'Pventa' => 0, 'serie' => '', 'numero' => 0, 'fecha' => '{d}', 'fecha1' => '{d}', 'formato' => 'f1', 'TipoImpresion' => '6']],
        'G15' => ['folder' => 'G15 Reporte Descuento Boletos', 'screen' => 'ReporteDescuentoBoletos', 'api' => 'ReporteDescuentoBoletos/DescuentoBoletosExcel',
            'what' => 'Boletos vendidos con descuento: precio, descuento, cajero y motivo.',
            'body' => ['CODI_EMPRESA' => 0, 'CODI_OFICINA' => 0, 'CODI_USUARIO' => 0, 'FECH_INICIO' => '{d}', 'FECH_FIN' => '{d}']],
        'G17' => ['folder' => 'G17 Reporte De Reintegro', 'screen' => 'ReporteReintegro', 'api' => 'ReporteReintegro/ReporteReintegroExcel',
            'what' => 'Reintegros (dinero devuelto) por oficina, punto de venta y cajero.',
            'body' => ['origen' => 0, 'empresa' => 0, 'usuario' => 0, 'ptoventa' => 0, 'fecha_inicial' => '{d}', 'fecha_final' => '{d}', 'panelControl545' => '0']],
        'G18' => ['folder' => 'G18 Historicos Fecha Abierta', 'screen' => 'HistoricosFechaAbierta', 'api' => 'HistoricosFechaAbierta/HistoricosFechaAbierta_Excel',
            'what' => 'Lo que pasó con cada boleto de fecha abierta: cuándo se usó, se postergó o se anuló.',
            'body' => ['EmpIdx' => '1', 'SucIdx' => '', 'PvtIdx' => '', 'DesIdx' => '', 'UsrIdx' => '', 'TOperacion' => '', 'FecIni' => '{d}', 'FecFin' => '{d}', 'Serie' => '', 'Numero' => 0, 'Formato' => 'Formato1']],
        'G21' => ['folder' => 'G21 Listado de Boletos Por Modulo', 'screen' => 'ListaBoletosModulo', 'api' => 'ListaBoletosModulo/ListaBoletosModuloExcel',
            'what' => 'Cada boleto del día con el módulo donde se vendió (boletería, web, agencia...), incluidos los anulados.',
            'body' => ['usuario' => '', 'FechaI' => '{d}', 'FechaF' => '{d}', 'Empresa' => 0, 'Sucursal' => 0, 'Cajero' => 0, 'Pventa' => 0, 'IdModulo' => 0, 'IncluirAnulados' => true]],
        'G22' => ['folder' => 'G22 Reporte De Deposito', 'screen' => 'ReporteDeDeposito', 'api' => 'ReporteDeDeposito/ReporteDeDepositoEXCEL',
            'what' => 'Depósitos al banco de cada oficina y cajero: para cuadrar caja contra banco.',
            'body' => ['origen' => 0, 'empresa' => 0, 'usuario' => 0, 'fecha_inicial' => '{d}', 'fecha_final' => '{d}', 'ptoventa' => 0, 'opcion' => 1]],
        // Not in the user's menu (his profile hides them): Jelaf's own number with an X.
        'GX17' => ['folder' => 'GX17 Reporte Cliente Credito', 'screen' => 'ClienteCredito', 'api' => 'ClienteCredito/ClienteCreditoExcelF1',
            'what' => 'Ventas a crédito a clientes empresa: cliente, documento, importe.',
            'body' => ['fechaI' => '{d}', 'fechaF' => '{d}', 'Codi_empresa' => 0, 'usr' => null, 'ruc' => ' ', 'dni' => ' ', 'td' => '', 'suc' => 0, 'ptventa' => 0, 'ori' => 0, 'des' => 0, 'usr2' => 0,
                'st' => 'F', 'Formato' => 1, 'empresa' => 'TODOS', 'impresion' => 0]],
        'GX20' => ['folder' => 'GX20 Lista Boletos Comision', 'screen' => 'ListaBoletosComision', 'api' => 'ListaBoletosComision/ListaBoletosComisionExcel',
            'what' => 'Boletos que pagan comisión (agencias, RedBus...): para el costo real de cada canal.',
            'body' => ['IdxEmp' => '1', 'OfiVta' => '', 'PtoVta' => '', 'FecIni' => '{d}', 'FecFin' => '{d}']],
        'GX23' => ['folder' => 'GX23 Reporte De Ocupabilidad', 'screen' => 'ReporteDeOcupabilidad', 'api' => 'ReporteDeOcupabilidad/ReporteOcupabilidadExcel',
            'what' => 'Ocupación de cada salida del día: asientos vendidos y libres por bus y turno.',
            'body' => ['Codi_empresa' => 0, 'ori' => 0, 'des' => 0, 'ptventa' => 0, 'fecha' => '{d}', 'hora' => '', 'formato' => 'f1', 'unidad' => '', 'Tip_Rpt' => '1']],
        'GX29' => ['folder' => 'GX29 Detracciones Encomiendas', 'screen' => 'DetraccionEncomiendas', 'api' => 'DetraccionEncomiendas/DetraccionEncomiendasExcel',
            'what' => 'Encomiendas sujetas a detracción (SUNAT): cliente, importe y detracción.',
            'body' => ['Emp_Idx' => '1', 'P_TipFecha' => 'E', 'Fec_Ini' => '{d}', 'Fec_Fin' => '{d}', 'Suc_Idx' => '', 'P_Cli_Ruc' => '', 'P_PorPagar' => true, 'P_CtaCte' => true, 'P_Efectivo' => true,
                'P_PendEntPP' => false, 'P_EntrgadoPP' => false, 'P_PendIng' => false]],
    ];

    /**
     * Not requested any more (user, 2026-12-15: "dejar de pedir los que llegan vacíos"): every night they came back empty
     * (G15, G22, GX23) or with Jelaf's own error (GX17). Their folders end in --VACIO-EXCLUIDO instead of --AUTOMATICO.
     */
    public const EXCLUDED = ['G15', 'G22', 'GX17', 'GX23'];

    /** Almost always empty (54 rows in 2026): asked once a month, the whole previous month, on the run that holds day 1. */
    public const MONTHLY = ['GX29'];

    public const EXCLUDED_SUFFIX = '--VACIO-EXCLUIDO';

    /** The reports the catalog run asks for (the excluded ones never). */
    public static function active(): array
    {
        return array_diff_key(self::ITEMS, array_flip(self::EXCLUDED));
    }

    /** The request of one item for one day. */
    public static function body(string $code, string $day): array
    {
        $dmy = date('d/m/Y', strtotime($day));

        return array_map(fn ($v) => $v === '{d}' ? $dmy : $v, self::ITEMS[$code]['body']);
    }

    /** The request of a monthly item for a whole month (YYYY-MM). */
    public static function monthBody(string $code, string $month): array
    {
        $first = date('d/m/Y', strtotime("$month-01"));
        $last = date('t/m/Y', strtotime("$month-01"));
        $b = self::ITEMS[$code]['body'];
        $out = [];
        foreach ($b as $k => $v) {
            $out[$k] = $v === '{d}' ? (preg_match('/(Fin|_fin|F$|final|1$)/i', $k) ? $last : $first) : $v;
        }

        return $out;
    }

    public static function folder(string $code): string
    {
        return self::ITEMS[$code]['folder'].(in_array($code, self::EXCLUDED, true) ? self::EXCLUDED_SUFFIX : '--AUTOMATICO');
    }
}
