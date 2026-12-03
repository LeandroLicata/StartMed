<?php

namespace App\Support\Asistente;

use Generator;

/**
 * Lo que dijo el usuario en un mensaje de voz, para que el historial guarde
 * su pregunta y no una etiqueta.
 *
 * El historial vive en el navegador y viaja como texto en cada pedido. Si de
 * un audio quedara solo «Mensaje de voz (6s)», la repregunta siguiente («¿y
 * eso donde lo veo?») llegaria sin contexto; reenviar el audio en cada turno
 * gastaria cuota del free tier. Por eso al modelo, que ya escucha el audio,
 * se le pide que arranque la respuesta con la transcripcion entre marcas. El
 * controlador la separa antes de abrir el stream y la manda en un header, y
 * el widget la pone en la burbuja y en el historial. Sin un segundo pedido.
 *
 * Si el modelo no respeta el formato no se rompe nada: no hay header, el
 * texto va entero a la respuesta y el historial se queda con la etiqueta.
 */
final class Transcripcion
{
    public const HEADER = 'X-Asistente-Transcripcion';

    public const INSTRUCCION = 'El usuario envió este mensaje de voz. Empezá tu respuesta con una línea que diga '
        .'exactamente [[transcripcion: …]], con lo que dijo el usuario en lugar de los puntos suspensivos. En la '
        .'línea siguiente respondé su consulta en español siguiendo las instrucciones del sistema.';

    private const MARCA = '/^\s*\[\[\s*transcripci[oó]n\s*:(.*?)\]\]/isu';

    /**
     * Si para entonces no se cerro la marca, el modelo no siguio el formato
     * (o la transcripcion es absurda) y se deja de esperar.
     */
    private const MAX_ESPERA = 3000;

    /**
     * Separa la transcripcion del principio de la respuesta. Consume solo lo
     * necesario para encontrarla; el resto sigue llegando en streaming.
     *
     * @param  iterable<string>  $trozos
     * @return array{0: ?string, 1: Generator<int, string>}
     */
    public static function separar(iterable $trozos, int $maxCaracteres): array
    {
        $iterador = self::iterar($trozos);
        $leido = '';

        // No se avanza el iterador despues de leer un trozo, sino antes del
        // siguiente: avanzar un generador ya trae el trozo que viene, y eso
        // haria esperar al proveedor sin necesidad. Lo hace seguir().
        while ($iterador->valid()) {
            $leido .= $iterador->current();
            $inicio = ltrim($leido);

            // La marca va primero: si lo que llego no arranca con «[», no hay.
            if ($inicio !== '' && $inicio[0] !== '[') {
                break;
            }

            if (preg_match(self::MARCA, $leido, $marca)) {
                return [
                    self::limpiar($marca[1], $maxCaracteres),
                    self::seguir(substr($leido, strlen($marca[0])), $iterador, recortarInicio: true),
                ];
            }

            if (strlen($leido) > self::MAX_ESPERA) {
                break;
            }

            $iterador->next();
        }

        return [null, self::seguir($leido, $iterador)];
    }

    /**
     * Una linea, sin comillas alrededor y con el mismo tope que un mensaje
     * escrito: vuelve en el historial y AsistenteRequest la valida como tal.
     */
    private static function limpiar(string $texto, int $maxCaracteres): ?string
    {
        $texto = preg_replace('/\s+/u', ' ', trim($texto)) ?? '';
        $texto = trim(preg_replace('/^["\'«“]+|["\'»”]+$/u', '', $texto) ?? '');
        $texto = mb_substr($texto, 0, $maxCaracteres);

        return $texto === '' ? null : $texto;
    }

    /**
     * @param  iterable<string>  $trozos
     * @return Generator<int, string>
     */
    private static function iterar(iterable $trozos): Generator
    {
        yield from $trozos;
    }

    /**
     * Lo ya leido y despues el resto del stream. Con $recortarInicio se saca
     * el espacio entre la marca y la respuesta, que puede llegar en el trozo
     * siguiente (la marca cerrada justo al final de uno).
     *
     * @return Generator<int, string>
     */
    private static function seguir(string $leido, Generator $iterador, bool $recortarInicio = false): Generator
    {
        // El trozo actual ya esta en $leido.
        if ($iterador->valid()) {
            $iterador->next();
        }

        $trozo = $leido;

        while (true) {
            if ($recortarInicio) {
                $trozo = ltrim($trozo);
                $recortarInicio = $trozo === '';
            }

            if ($trozo !== '') {
                yield $trozo;
            }

            if (! $iterador->valid()) {
                return;
            }

            $trozo = $iterador->current();
            $iterador->next();
        }
    }
}
