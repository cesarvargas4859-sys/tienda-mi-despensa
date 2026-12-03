<?php
declare(strict_types=1);

/**
 * Validaciones reutilizables. Acumula los errores por campo para que la vista
 * pueda mostrarlos junto a cada control del formulario.
 */
final class Validador
{
    // Longitud mínima que ya usaba el proyecto. 72 es el límite de bcrypt.
    public const CLAVE_LONGITUD_MINIMA = 8;
    public const CLAVE_LONGITUD_MAXIMA = 72;

    /** @var array<string, string[]> */
    private array $errores = [];

    public function error(string $campo, string $mensaje): void
    {
        $this->errores[$campo][] = $mensaje;
    }

    public function tieneError(string $campo): bool
    {
        return isset($this->errores[$campo]);
    }

    public function errores(): array
    {
        return $this->errores;
    }

    public function esValido(): bool
    {
        return $this->errores === [];
    }

    /** Quita espacios al inicio y al final, incluidos los espacios Unicode. */
    public static function limpiar($valor): ?string
    {
        if ($valor === null) {
            return '';
        }
        if (!is_string($valor)) {
            return null;
        }
        return preg_replace('/^[\s\p{Z}]+|[\s\p{Z}]+$/u', '', $valor);
    }

    public function texto(string $campo, $valor, string $etiqueta, int $max, bool $obligatorio = true, int $min = 1): ?string
    {
        $valor = self::limpiar($valor);

        if ($valor === null) {
            $this->error($campo, "El campo $etiqueta no es válido.");
            return null;
        }
        if ($valor === '') {
            if ($obligatorio) {
                $this->error($campo, "El campo $etiqueta es obligatorio y no puede contener solo espacios.");
            }
            return null;
        }

        $longitud = mb_strlen($valor);
        if ($longitud < $min) {
            $this->error($campo, "El campo $etiqueta debe tener al menos $min caracteres.");
        } elseif ($longitud > $max) {
            $this->error($campo, "El campo $etiqueta no puede tener más de $max caracteres.");
        }

        return $valor;
    }

    public function correo(string $campo, $valor, bool $obligatorio = true): ?string
    {
        $correo = $this->texto($campo, $valor, 'Correo', 150, $obligatorio);
        if ($correo !== null && !$this->tieneError($campo) && !filter_var($correo, FILTER_VALIDATE_EMAIL)) {
            $this->error($campo, 'El correo no tiene un formato válido (ejemplo: nombre@dominio.com).');
        }
        return $correo;
    }

    public function telefono(string $campo, $valor, bool $obligatorio = false): ?string
    {
        $telefono = $this->texto($campo, $valor, 'Teléfono', 20, $obligatorio);
        if ($telefono !== null && !preg_match('/^[0-9+() -]{6,20}$/', $telefono)) {
            $this->error($campo, 'El teléfono solo admite números, espacios, +, - y paréntesis (6 a 20 caracteres).');
        }
        return $telefono;
    }

    public function opcion(string $campo, $valor, string $etiqueta, array $permitidos, bool $obligatorio = true): ?string
    {
        $valor = $this->texto($campo, $valor, $etiqueta, 50, $obligatorio);
        if ($valor !== null && !in_array($valor, $permitidos, true)) {
            $this->error($campo, "Selecciona una opción válida en $etiqueta.");
            return null;
        }
        return $valor;
    }

    public function entero(string $campo, $valor, string $etiqueta, int $max = 1000000): ?int
    {
        $texto = $this->texto($campo, $valor, $etiqueta, 20);
        if ($texto === null) {
            return null;
        }

        if (preg_match('/^-\d+([.,]\d+)?$/', $texto)) {
            $this->error($campo, "El campo $etiqueta no puede ser negativo.");
        } elseif (preg_match('/^\d+[.,]\d+$/', $texto)) {
            $this->error($campo, "El campo $etiqueta debe ser un número entero, sin decimales.");
        } elseif (!preg_match('/^\d+$/', $texto)) {
            $this->error($campo, "El campo $etiqueta debe ser un número.");
        } elseif ((int) $texto > $max) {
            $this->error($campo, "El campo $etiqueta no puede ser mayor que $max.");
        } else {
            return (int) $texto;
        }
        return null;
    }

    /** Devuelve el valor como texto para conservar la precisión DECIMAL. */
    public function decimal(string $campo, $valor, string $etiqueta, float $max = 99999999.99): ?string
    {
        $texto = $this->texto($campo, $valor, $etiqueta, 20);
        if ($texto === null) {
            return null;
        }

        if (preg_match('/^-\d+([.,]\d+)?$/', $texto)) {
            $this->error($campo, "El campo $etiqueta no puede ser negativo.");
        } elseif (!preg_match('/^\d+(\.\d+)?$/', $texto)) {
            $this->error($campo, "El campo $etiqueta debe ser un número (usa punto para los decimales).");
        } elseif (preg_match('/\.\d{3,}$/', $texto)) {
            $this->error($campo, "El campo $etiqueta admite como máximo dos decimales.");
        } elseif ((float) $texto > $max) {
            $this->error($campo, "El campo $etiqueta no puede ser mayor que " . number_format($max, 2, '.', '') . '.');
        } else {
            return $texto;
        }
        return null;
    }

    public function fecha(string $campo, $valor, string $etiqueta, bool $obligatorio = false): ?string
    {
        $texto = $this->texto($campo, $valor, $etiqueta, 10, $obligatorio);
        if ($texto === null) {
            return null;
        }

        $fecha = DateTime::createFromFormat('!Y-m-d', $texto);
        if (!$fecha || $fecha->format('Y-m-d') !== $texto) {
            $this->error($campo, "El campo $etiqueta debe ser una fecha válida.");
            return null;
        }
        return $texto;
    }

    /** Valida la complejidad. La contraseña no se recorta: los espacios cuentan. */
    public function clave(string $campo, $valor): void
    {
        if (!is_string($valor) || $valor === '') {
            $this->error($campo, 'Escribe una contraseña.');
            return;
        }
        foreach (self::requisitosFaltantes($valor) as $mensaje) {
            $this->error($campo, $mensaje);
        }
    }

    /** @return string[] Requisitos de la contraseña que no se cumplen. */
    public static function requisitosFaltantes(string $clave): array
    {
        $faltan = [];
        if (mb_strlen($clave) < self::CLAVE_LONGITUD_MINIMA) {
            $faltan[] = 'La contraseña debe tener al menos ' . self::CLAVE_LONGITUD_MINIMA . ' caracteres.';
        }
        if (strlen($clave) > self::CLAVE_LONGITUD_MAXIMA) {
            $faltan[] = 'La contraseña no puede superar ' . self::CLAVE_LONGITUD_MAXIMA . ' caracteres.';
        }
        if (!preg_match('/[A-Z]/', $clave)) {
            $faltan[] = 'La contraseña debe incluir al menos una letra mayúscula.';
        }
        if (!preg_match('/[a-z]/', $clave)) {
            $faltan[] = 'La contraseña debe incluir al menos una letra minúscula.';
        }
        if (!preg_match('/[0-9]/', $clave)) {
            $faltan[] = 'La contraseña debe incluir al menos un número.';
        }
        if (!preg_match('/[^A-Za-z0-9]/', $clave)) {
            $faltan[] = 'La contraseña debe incluir al menos un símbolo (por ejemplo: @ # $ % & * !).';
        }
        return $faltan;
    }
}
