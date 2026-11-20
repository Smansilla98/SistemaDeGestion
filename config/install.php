<?php

/**
 * Perfil de la instalación actual. Se elige con INSTALL_PROFILE (por defecto "altoque").
 * El archivo vive en profiles/<nombre>.php. Ver profiles/_plantilla.php.
 */
$nombre = (string) env('INSTALL_PROFILE', 'altoque');

if (preg_match('/^[a-z0-9][a-z0-9_-]*$/', $nombre) !== 1) {
    throw new RuntimeException("INSTALL_PROFILE inválido: [{$nombre}]. Usá solo letras minúsculas, números, guion o guion bajo.");
}

$archivo = base_path("profiles/{$nombre}.php");

if (! is_file($archivo)) {
    throw new RuntimeException("No existe el perfil de instalación [{$nombre}] en profiles/{$nombre}.php.");
}

return require $archivo;
