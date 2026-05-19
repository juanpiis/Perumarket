<?php
declare(strict_types=1);
require_once __DIR__ . '/conexion.php';

session_unset();
session_destroy();
session_start();
flashMensaje('exito', 'Sesión cerrada correctamente.');
redirigir('index.php');