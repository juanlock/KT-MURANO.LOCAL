<?php

use Illuminate\Database\Migrations\Migration;
use Illuminate\Support\Facades\DB;

/*
 * Turismo Cautivo's suggested automatic replies, filled (user, 2026-12-04: "no sabe qué poner en los corchetes, así que
 * autollénalo" / "no tenemos esos datos"): the [ ... ] blanks get the data published on turismocautivo.com (online sales
 * online.turismocautivo.com, phones (01) 480-1331 and (074) 527110, the agencies page, the payment methods) and the
 * sentences that asked for data the company does not have (deadlines, costs, hours before departure) are rewritten so
 * they do not need it. Only a reply whose text still has a "[" is replaced, so a text someone already edited stays; the
 * on / off state is never touched. By the form's company and kind, not by id. Safe to run twice.
 */
return new class extends Migration
{
    private const PHONES = "(01) 480-1331 (Lima, Trujillo y Chepén) o (074) 527110 (Chiclayo)";

    private function texts(): array
    {
        $p = self::PHONES;
        $end = "\n\nSu número de consulta es {number}.";

        return [
            'Comprar pasaje' => "Hola {name}, gracias por escribirnos.\n\nPuede comprar su pasaje:\n- En línea: https://online.turismocautivo.com/\n- En nuestras agencias de Lima, Trujillo, Chepén y Chiclayo (direcciones en https://www.turismocautivo.com/agencias.html).\n- Por teléfono: {$p}.\n\nAceptamos tarjeta de débito o crédito, efectivo y Yape.\nSi nos indica origen, destino, fecha y número de pasajeros le ayudamos a reservar.{$end}",
            'Precios y horarios' => "Hola {name}, gracias por escribirnos.\n\nNuestras salidas entre Lima, Trujillo, Chepén y Chiclayo son diarias. Para ver los horarios y precios del día que necesita, entre a https://online.turismocautivo.com/ y elija su ruta y fecha, o llámenos al {$p}.\nLos precios pueden variar según la fecha y el tipo de asiento.{$end}",
            'Copia de boleto' => "Hola {name}, recibimos su pedido de copia de boleto.\n\nPara enviársela necesitamos: número de boleto, fecha de viaje, ruta y DNI del pasajero. Respóndanos a este correo con esos datos y se la enviaremos a la brevedad.{$end}",
            'Reprogramar viaje' => "Hola {name}, recibimos su pedido para reprogramar su viaje.\n\nPara reprogramarlo comuníquese con nosotros antes de la hora de salida, en cualquiera de nuestras agencias o al {$p}. Tenga a mano su número de boleto y su DNI; allí le indicarán las condiciones según su boleto.{$end}",
            'Confirmar mi pasaje' => "Hola {name}, recibimos su consulta.\n\nPara confirmar su pasaje respóndanos a este correo con el número de boleto, la fecha y la ruta, y lo verificamos. También puede llamarnos al {$p}.{$end}",
            'Encomiendas' => "Hola {name}, gracias por escribirnos.\n\nRecibimos encomiendas en nuestras agencias de Lima, Trujillo, Chepén y Chiclayo (direcciones en https://www.turismocautivo.com/agencias.html). El costo depende del tamaño y del destino: se lo indican en la agencia o al {$p}.{$end}",
        ];
    }

    public function up(): void
    {
        $cid = (int) DB::table('companies')->where('name', 'like', 'Turismo Cautivo%')->whereNull('deleted_at')->value('id');
        if (! $cid) {
            return;
        }
        foreach (DB::table('forms')->where('company_id', $cid)->whereNull('deleted_at')->get(['id', 'settings']) as $f) {
            $s = json_decode((string) $f->settings, true) ?: [];
            if (($s['kind'] ?? '') !== 'contact' || empty($s['topic_replies'])) {
                continue;
            }
            $changed = false;
            foreach ($this->texts() as $topic => $text) {
                $r = $s['topic_replies'][$topic] ?? null;
                if ($r && str_contains((string) ($r['message'] ?? ''), '[')) {
                    $s['topic_replies'][$topic]['message'] = $text;
                    $changed = true;
                }
            }
            if ($changed) {
                DB::table('forms')->where('id', $f->id)->update(['settings' => json_encode($s), 'updated_at' => now()]);
            }
        }
    }

    public function down(): void
    {
    }
};
