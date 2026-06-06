<?php
require_once '../config/bootstrap.php';

$conn = bootstrap_conexao();
bootstrap_inicializar_banco($conn);

$controller = new App\Controllers\LeituraController($conn);
$controller->receberDados();