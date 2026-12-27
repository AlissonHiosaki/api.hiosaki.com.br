<?php
// api_login.php (Estrutura segura contra SQLi)

header("Content-Type: application/json");

// 1. Captura o JSON enviado pelo corpo da requisição (Payload)
$dadosRecebidos = json_decode(file_get_contents("php://input"), true);

$username = $dadosRecebidos['username'] ?? null;
$password = $dadosRecebidos['password'] ?? null;

if (!$username || !$password) {
    echo json_encode(["status" => "error", "message" => "Campos obrigatórios ausentes."]);
    exit;
}

try {
    // 2. O comando SQL NÃO concatena variáveis diretamente
    // Usamos um placeholder "?" que força o banco a ler a entrada estritamente como texto
    $stmt = $pdo->prepare("SELECT id, usuario, senha_hash FROM usuarios WHERE usuario = ?");
    $stmt->execute([$username]); // Os dados entram aqui, totalmente neutralizados
    
    $usuarioValido = $stmt->fetch(PDO::FETCH_ASSOC);

    // 3. Verificação segura da senha criptografada
    if ($usuarioValido && password_verify($password, $usuarioValido['senha_hash'])) {
        // Sucesso: Gere o token de acesso aqui
        echo json_encode([
            "status" => "success",
            "message" => "Autenticado com sucesso!",
            "token" => "seu_token_jwt_aqui"
        ]);
    } else {
        // Resposta genérica para não dar pistas a atacantes
        echo json_encode(["status" => "error", "message" => "Usuário ou senha incorretos."]);
    }

} catch (PDOException $e) {
    // NUNCA exiba $e->getMessage() em produção para não revelar a estrutura do banco
    echo json_encode(["status" => "error", "message" => "Erro interno no servidor."]);
}
