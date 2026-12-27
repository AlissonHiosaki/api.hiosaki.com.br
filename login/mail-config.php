<?php
declare(strict_types=1);

use PHPMailer\PHPMailer\PHPMailer;
use PHPMailer\PHPMailer\OAuthTokenProvider;
use League\OAuth2\Client\Provider\GenericProvider;

define('RESET_SITE_URL', getenv('HIOSAKI_RESET_URL') ?: 'https://hpanel.hiosaki.com.br/login/?modo=reset&token=');
define('HIOSAKI_MAIL_ENV', getenv('HIOSAKI_MAIL_ENV') ?: '/home/alisson/.hpanel-mail.env');
define('SMTP_FROM_NAME', 'SRV-HIOSAKI');

function carregarMailEnv(): array {
    if (!is_readable(HIOSAKI_MAIL_ENV)) {
        throw new RuntimeException('Configuração OAuth2 de e-mail indisponível.');
    }

    $cfg = parse_ini_file(HIOSAKI_MAIL_ENV, false, INI_SCANNER_RAW);
    if (!is_array($cfg)) {
        throw new RuntimeException('Não foi possível carregar a configuração OAuth2 de e-mail.');
    }

    foreach (['TENANT_ID', 'CLIENT_ID', 'CLIENT_SECRET', 'SMTP_USER'] as $campo) {
        if (!isset($cfg[$campo]) || trim((string)$cfg[$campo]) === '') {
            throw new RuntimeException('Configuração OAuth2 incompleta: '.$campo);
        }
    }

    return $cfg;
}

function carregarMailerAutoload(): void {
    $candidatos = [
        dirname(__DIR__).'/vendor/autoload.php', // /public_html/vendor
        __DIR__.'/vendor/autoload.php',          // fallback local
    ];

    foreach ($candidatos as $autoload) {
        if (is_file($autoload)) {
            require_once $autoload;
            if (class_exists(PHPMailer::class) && class_exists(GenericProvider::class)) {
                return;
            }
        }
    }

    throw new RuntimeException('Dependências de e-mail ausentes (PHPMailer / league/oauth2-client).');
}

function enviarReset(string $email, string $nome, string $link): bool {
    try {
        carregarMailerAutoload();
        $cfg = carregarMailEnv();

        $provider = new GenericProvider([
            'clientId'                => (string)$cfg['CLIENT_ID'],
            'clientSecret'            => (string)$cfg['CLIENT_SECRET'],
            'urlAuthorize'            => 'https://login.microsoftonline.com/'.rawurlencode((string)$cfg['TENANT_ID']).'/oauth2/v2.0/authorize',
            'urlAccessToken'          => 'https://login.microsoftonline.com/'.rawurlencode((string)$cfg['TENANT_ID']).'/oauth2/v2.0/token',
            'urlResourceOwnerDetails' => '',
        ]);

        $token = $provider->getAccessToken('client_credentials', [
            'scope' => 'https://outlook.office365.com/.default',
        ]);

        $smtpUser = trim((string)$cfg['SMTP_USER']);

        $oauth = new class($token, $smtpUser) implements OAuthTokenProvider {
            public function __construct(
                private $token,
                private string $email
            ) {}

            public function getOauth64(): string {
                return base64_encode(
                    'user='.$this->email."\001".
                    'auth=Bearer '.$this->token->getToken()."\001\001"
                );
            }
        };

        $mail = new PHPMailer(true);
        $mail->isSMTP();
        $mail->Host = 'smtp.office365.com';
        $mail->Port = 587;
        $mail->SMTPAuth = true;
        $mail->AuthType = 'XOAUTH2';
        $mail->SMTPSecure = PHPMailer::ENCRYPTION_STARTTLS;
        $mail->setOAuth($oauth);
        $mail->SMTPDebug = 0;
        $mail->CharSet = 'UTF-8';
        $mail->Timeout = 20;

        $mail->setFrom($smtpUser, SMTP_FROM_NAME);
        $mail->addAddress($email, $nome);
        $mail->isHTML(true);
        $mail->Subject = 'Redefinir senha • SRV-HIOSAKI';

        $nomeSeguro = htmlspecialchars($nome, ENT_QUOTES, 'UTF-8');
        $linkSeguro = htmlspecialchars($link, ENT_QUOTES, 'UTF-8');

        $mail->Body = <<<HTML
<!DOCTYPE html>
<html lang="pt-br">
<head>
<meta charset="UTF-8">
<meta name="viewport" content="width=device-width, initial-scale=1.0">
<title>Redefinir senha • HPanel</title>
</head>
<body style="margin:0;background:#020617;font-family:Arial,Helvetica,sans-serif;color:#e2e8f0">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" style="background:#020617;padding:36px 14px">
<tr>
<td align="center">
<table role="presentation" width="100%" cellspacing="0" cellpadding="0" 
style="max-width:600px;background:#0f172a;border:1px solid #1e293b;border-radius:30px;overflow:hidden">
<tr>
<td style="padding:30px 32px;border-bottom:1px solid #1e293b;text-align:center">
<div style="font-size:24px;font-weight:800;color:#fff"><b>SRV</b><strong style="color:#2563eb;">-HIOSAKI</strong></div>
<div style="margin-top:7px;color:white;font-size:13px">HPanel • Segurança da conta</div>
</td>
</tr>
<tr>
<td style="padding:36px 32px">
<h1 style="margin:0 0 18px;color:#fff;font-size:24px">Redefinição de senha</h1>
<p style="color:#cbd5e1;font-size:15px;line-height:1.7">Olá, <strong>{$nomeSeguro}</strong>.</p>
<p style="color:#94a3b8;font-size:15px;line-height:1.7">
    Recebemos uma solicitação para redefinir a senha da sua conta HPanel.</p>
<table role="presentation" cellspacing="0" cellpadding="0" style="margin:28px 0">
<tr>
<td bgcolor="#2563eb" style="border-radius:30px;">
<a href="{$linkSeguro}" 
style="display:inline-block;padding:15px 28px;color:#fff;text-decoration:none;font-size:15px;font-weight:700">Criar nova senha</a>
</td>
</tr>
</table>
<p style="color:#94a3b8;font-size:14px;line-height:1.7">Este link expira em 
   <strong style="color:#fff">30 minutos</strong>.</p>
<p style="color:#64748b;font-size:13px;line-height:1.6;margin-top:28px">
    Se você não solicitou esta alteração, ignore esta mensagem.</p>
</td>
</tr>
<tr>
<td style="padding:20px 32px;background:#020617;text-align:center;color:#475569;font-size:15px">
    SRV-HIOSAKI • HPanel
<br>Mensagem automática — não responda este e-mail.
<br>Caso o reset de senha está com erro contatar o 
<a style="
text-align:center;
color:white;
font-size:15px;padding:2px;
border-radius: 20px;border:none;" 
href="https://hiosaki.com.br/suporte/passwd">Suporte</a>
</td></tr></table></td></tr></table></body></html>
HTML;

        $mail->AltBody = "Olá, {$nome}.\n\nRedefina sua senha:\n{$link}\n\nEste link expira em 30 minutos.\n\nSRV-HIOSAKI";
        $mail->send();
        return true;
    } catch (Throwable $e) {
        // Não registrar token de reset, access token ou Client Secret.
        error_log('[HIOSAKI MAIL OAUTH] '.$e->getMessage());
        return false;
    }
}


function enviarCodigoTrocaSenha(string $email, string $nome, string $codigo): bool {
    try {
        carregarMailerAutoload();
        $cfg = carregarMailEnv();
        $provider = new GenericProvider([
            'clientId'=>(string)$cfg['CLIENT_ID'], 'clientSecret'=>(string)$cfg['CLIENT_SECRET'],
            'urlAuthorize'=>'https://login.microsoftonline.com/'.rawurlencode((string)$cfg['TENANT_ID']).'/oauth2/v2.0/authorize',
            'urlAccessToken'=>'https://login.microsoftonline.com/'.rawurlencode((string)$cfg['TENANT_ID']).'/oauth2/v2.0/token',
            'urlResourceOwnerDetails'=>'',
        ]);
        $token=$provider->getAccessToken('client_credentials',['scope'=>'https://outlook.office365.com/.default']);
        $smtpUser=trim((string)$cfg['SMTP_USER']);
        $oauth=new class($token,$smtpUser) implements OAuthTokenProvider {
            public function __construct(private $token, private string $email) {}
            public function getOauth64(): string { return base64_encode('user='.$this->email."\001".'auth=Bearer '.$this->token->getToken()."\001\001"); }
        };
        $mail=new PHPMailer(true); $mail->isSMTP(); $mail->Host='smtp.office365.com'; $mail->Port=587;
        $mail->SMTPAuth=true; $mail->AuthType='XOAUTH2'; $mail->SMTPSecure=PHPMailer::ENCRYPTION_STARTTLS;
        $mail->setOAuth($oauth); $mail->CharSet='UTF-8'; $mail->Timeout=20;
        $mail->setFrom($smtpUser, SMTP_FROM_NAME); $mail->addAddress($email,$nome); $mail->isHTML(true);
        $mail->Subject='Código para alterar sua senha • SRV-HIOSAKI';
        $n=htmlspecialchars($nome,ENT_QUOTES,'UTF-8'); $c=htmlspecialchars($codigo,ENT_QUOTES,'UTF-8');
        $mail->Body='<!doctype html><html><body style="margin:0;background:#020617;font-family:Arial;color:#e2e8f0"><table width="100%" cellpadding="0" cellspacing="0" style="padding:36px 14px"><tr><td align="center"><table width="100%" style="max-width:580px;background:#0f172a;border:1px solid #1e293b;border-radius:28px"><tr><td style="padding:32px"><div style="font-size:22px;font-weight:800;color:#fff">SRV-<span style="color:#2563eb">HIOSAKI</span></div><h1 style="color:#fff;font-size:22px;margin-top:28px">Confirme a alteração de senha</h1><p style="color:#94a3b8;line-height:1.7">Olá, <b style="color:#fff">'.$n.'</b>. Digite este código no HPanel:</p><div style="margin:28px 0;padding:20px;border-radius:18px;background:#020617;text-align:center;font-size:34px;letter-spacing:10px;font-weight:900;color:#60a5fa">'.$c.'</div><p style="color:#94a3b8">O código expira em <b style="color:#fff">10 minutos</b> e só pode ser usado uma vez.</p><p style="color:#64748b;font-size:13px">Se você não solicitou a alteração, ignore esta mensagem.</p></td></tr></table></td></tr></table></body></html>';
        $mail->AltBody="Olá, {$nome}. Seu código para alterar a senha é: {$codigo}. Ele expira em 10 minutos.";
        $mail->send(); return true;
    } catch (Throwable $e) { error_log('[HIOSAKI MAIL CODIGO] '.$e->getMessage()); return false; }
}
