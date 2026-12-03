<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Validation\Rule;
use Illuminate\Validation\Validator;

/**
 * La conversacion que manda el widget. El historial vive en el navegador y
 * viaja entero en cada pedido; aca se le ponen los topes (cantidad de turnos
 * y largo de lo que escribe el usuario) para que no se pueda inflar el
 * prompt.
 */
class AsistenteRequest extends FormRequest
{
    /**
     * Las respuestas del asistente vuelven en el historial y pueden ser mas
     * largas que lo que se le deja escribir al usuario.
     */
    private const MAX_CARACTERES_RESPUESTA = 6000;

    public function authorize(): bool
    {
        return true;
    }

    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        $tieneAudio = $this->filled('audio');

        return [
            'mensajes' => [
                $tieneAudio ? 'present' : 'required',
                'array',
                $tieneAudio ? 'min:0' : 'min:1',
                'max:'.config('asistente.max_mensajes'),
            ],
            'mensajes.*' => ['required', 'array:rol,texto'],
            'mensajes.*.rol' => ['required', Rule::in(['usuario', 'asistente'])],
            'mensajes.*.texto' => ['required', 'string', 'max:'.self::MAX_CARACTERES_RESPUESTA],
            'audio' => ['nullable', 'array:mime_type,datos'],
            'audio.mime_type' => ['required_with:audio', 'string', 'max:100'],
            'audio.datos' => ['required_with:audio', 'string'],
        ];
    }

    /**
     * @return array<int, callable>
     */
    public function after(): array
    {
        return [function (Validator $validator) {
            if ($validator->errors()->isNotEmpty()) {
                return;
            }

            $mensajes = $this->input('mensajes', []);
            $tieneAudio = is_array($this->input('audio'));

            // Sin audio, la conversacion arranca y termina en el usuario. Con
            // audio, el turno actual es el propio audio: el historial puede
            // estar vacio o arrancar en un mensaje previo del usuario.
            if (! $tieneAudio) {
                if (head($mensajes)['rol'] !== 'usuario' || last($mensajes)['rol'] !== 'usuario') {
                    $validator->errors()->add('mensajes', 'La conversación tiene que empezar y terminar con un mensaje tuyo.');
                }
            } elseif ($mensajes !== [] && head($mensajes)['rol'] !== 'usuario') {
                $validator->errors()->add('mensajes', 'La conversación tiene que empezar con un mensaje tuyo.');
            }

            $maximo = (int) config('asistente.max_caracteres');

            foreach ($mensajes as $i => $mensaje) {
                if ($mensaje['rol'] === 'usuario' && mb_strlen($mensaje['texto']) > $maximo) {
                    $validator->errors()->add("mensajes.$i.texto", "Cada mensaje puede tener hasta $maximo caracteres.");
                }
            }

            if ($tieneAudio) {
                $mime = $this->normalizarMime((string) $this->input('audio.mime_type'));
                $permitidos = (array) config('asistente.audio_mimes', []);

                if (! in_array($mime, $permitidos, true)) {
                    $validator->errors()->add('audio.mime_type', 'Formato de audio no soportado.');
                }

                $decodificado = base64_decode((string) $this->input('audio.datos'), true);

                if ($decodificado === false || $decodificado === '') {
                    $validator->errors()->add('audio.datos', 'El audio enviado no es válido.');
                } elseif (strlen($decodificado) > (int) config('asistente.max_audio_bytes')) {
                    $validator->errors()->add('audio.datos', 'El audio es demasiado largo.');
                }
            }
        }];
    }

    /**
     * @return array<string, string>
     */
    public function attributes(): array
    {
        return [
            'mensajes' => 'conversación',
            'mensajes.*.rol' => 'rol',
            'mensajes.*.texto' => 'mensaje',
            'audio' => 'audio',
            'audio.mime_type' => 'formato de audio',
            'audio.datos' => 'contenido del audio',
        ];
    }

    /**
     * @return list<array{rol: 'usuario'|'asistente', texto: string}>
     */
    public function mensajes(): array
    {
        return array_map(
            fn (array $mensaje) => ['rol' => $mensaje['rol'], 'texto' => $mensaje['texto']],
            array_values($this->validated('mensajes', [])),
        );
    }

    /**
     * @return array{mime_type: string, datos: string}|null
     */
    public function audio(): ?array
    {
        $audio = $this->validated('audio');

        if (! is_array($audio)) {
            return null;
        }

        return [
            'mime_type' => $this->normalizarMime($audio['mime_type']),
            'datos' => $audio['datos'],
        ];
    }

    private function normalizarMime(string $mime): string
    {
        return strtolower(trim(explode(';', $mime, 2)[0]));
    }
}
