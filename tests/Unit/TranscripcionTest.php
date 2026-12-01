<?php

namespace Tests\Unit;

use App\Support\Asistente\Transcripcion;
use Generator;
use PHPUnit\Framework\TestCase;
use RuntimeException;

class TranscripcionTest extends TestCase
{
    /**
     * @param  list<string>  $trozos
     * @return array{0: ?string, 1: string}
     */
    private function separar(array $trozos, int $max = 500): array
    {
        [$transcripcion, $resto] = Transcripcion::separar($trozos, $max);

        return [$transcripcion, implode('', iterator_to_array($resto, false))];
    }

    public function test_separa_la_transcripcion_aunque_llegue_partida_en_varios_trozos(): void
    {
        [$transcripcion, $resto] = $this->separar([
            '[[transcrip',
            'cion: ¿Dónde veo mi ',
            'agenda?]]',
            "\nEn Agenda (/cirujano/agenda).",
        ]);

        $this->assertSame('¿Dónde veo mi agenda?', $transcripcion);
        $this->assertSame('En Agenda (/cirujano/agenda).', $resto);
    }

    public function test_acepta_la_marca_con_tilde_mayusculas_y_comillas(): void
    {
        [$transcripcion, $resto] = $this->separar(["  [[Transcripción: «Hola,\n ¿cómo subo un estudio?»]] En Estudios."]);

        $this->assertSame('Hola, ¿cómo subo un estudio?', $transcripcion);
        $this->assertSame('En Estudios.', $resto);
    }

    public function test_sin_marca_devuelve_la_respuesta_entera(): void
    {
        [$transcripcion, $resto] = $this->separar(['Podés verla ', 'en Agenda.']);

        $this->assertNull($transcripcion);
        $this->assertSame('Podés verla en Agenda.', $resto);
    }

    public function test_si_la_marca_no_se_cierra_no_se_pierde_texto(): void
    {
        $largo = '[[transcripcion: '.str_repeat('a', 4000);

        [$transcripcion, $resto] = $this->separar([$largo, ' fin']);

        $this->assertNull($transcripcion);
        $this->assertSame($largo.' fin', $resto);
    }

    public function test_recorta_la_transcripcion_al_largo_de_un_mensaje(): void
    {
        [$transcripcion] = $this->separar(['[[transcripcion: '.str_repeat('é', 30).']] ok'], 10);

        $this->assertSame(str_repeat('é', 10), $transcripcion);
    }

    public function test_una_marca_vacia_no_cuenta_como_transcripcion(): void
    {
        [$transcripcion, $resto] = $this->separar(['[[transcripcion:   ]]Respuesta']);

        $this->assertNull($transcripcion);
        $this->assertSame('Respuesta', $resto);
    }

    public function test_solo_consume_lo_necesario_y_el_resto_sigue_en_streaming(): void
    {
        $leidos = 0;
        $trozos = (function () use (&$leidos): Generator {
            foreach (['[[transcripcion: hola]]', ' uno', ' dos'] as $trozo) {
                $leidos++;

                yield $trozo;
            }
        })();

        [$transcripcion, $resto] = Transcripcion::separar($trozos, 500);

        $this->assertSame('hola', $transcripcion);
        $this->assertSame(1, $leidos);

        $this->assertSame('uno dos', implode('', iterator_to_array($resto, false)));
        $this->assertSame(3, $leidos);
    }

    public function test_un_corte_del_proveedor_al_principio_se_propaga(): void
    {
        $trozos = (function (): Generator {
            yield '[[transcrip';

            throw new RuntimeException('cortado');
        })();

        $this->expectException(RuntimeException::class);

        Transcripcion::separar($trozos, 500);
    }
}
