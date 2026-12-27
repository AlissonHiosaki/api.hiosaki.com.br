<?php
require_once __DIR__.'/config.php';
try {
    if($_SERVER['REQUEST_METHOD']!=='GET') jsonResponse(['success'=>false,'message'=>'Método não permitido'],405);
    jsonResponse(['success'=>true,'user'=>usuarioPorToken()]);
} catch(Throwable $e) {
    error_log('[HIOSAKI ME] '.$e->getMessage());
    jsonResponse(['success'=>false,'message'=>'Erro interno.'],500);
}
