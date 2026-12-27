<?php
require_once $_SERVER['DOCUMENT_ROOT'] . '/erros/config.php';

http_response_code(404);

function e($value): string {
    return htmlspecialchars(
        trim((string) $value),
        ENT_QUOTES,
        'UTF-8'
    );
}

$ErroTitle    = (string)($brand['Erro'] ?? '401 — Acesso não autorizado');
$ErroStatus    = (string)($brand['ErroStatus'] ?? 'Você precisa fazer login para acessar esta página.');
$ErroLabel    = (string)($brand['ErroLabel'] ?? 'Acesso não autorizado');
$ErroCod    = (string)($brand['ErroLabel'] ?? '401');
?>
<!DOCTYPE html>
<html lang="pt-BR">

<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1, viewport-fit=cover">
    <meta name="theme-color" content="#080e1a">
    <meta name="robots" content="noindex, follow">
    <title>
        <?= e($ErroTitle) ?> |
        <?= e($title) ?>
    </title>
    <meta name="description" content="Página não encontrada">
    <link rel="icon" href="<?= e($favicon) ?>">
    <!-- Tailwind CSS -->
    <script src="https://cdn.jsdelivr.net/npm/@tailwindcss/browser@4"></script>
    <!-- Bootstrap Icons -->
    <link rel="stylesheet" href="https://cdn.jsdelivr.net/npm/bootstrap-icons@1.11.3/font/bootstrap-icons.min.css">
    <!-- Fonte -->
    <link rel="stylesheet"
        href="https://fonts.googleapis.com/css2?family=Inter:wght@400;500;600;700;800;900&display=swap">
    <style type="text/tailwindcss">
        @custom-variant dark (&:where(.dark, .dark *));

        @theme {
            --font-sans: "Inter", sans-serif;
            --animate-appear: appear 0.65s ease-out both;

            @keyframes appear {
                from {
                    opacity: 0;
                    transform: translateY(16px);
                }
                to {
                    opacity: 1;
                    transform: translateY(0);
                }
            }
        }
    </style>

    <script>
        (() => {
            let theme = null;

            try {
                theme = localStorage.getItem('hiosaki-theme');
            } catch (error) { }

            const dark = theme
                ? theme === 'dark'
                : window.matchMedia('(prefers-color-scheme: dark)').matches;

            document.documentElement.classList.toggle('dark', dark);
        })();
    </script>
</head>

<body class=" overflow-hidden
    min-h-dvh
    bg-slate-100 text-slate-900
    dark:bg-[#080e1a] dark:text-slate-100
    font-sans antialiased
    transition-colors duration-300
    selection:bg-blue-600 selection:text-white
">

    <!-- BACKGROUND -->
    <div class="fixed inset-0 pointer-events-none overflow-hidden">

        <img src="<?= e($background) ?>" alt="" class="absolute inset-0 h-full w-full object-cover
                   opacity-[0.12] dark:opacity-[0.08]">

        <div class="absolute inset-0
                    bg-gradient-to-b
                    from-white/40 to-slate-100/80
                    dark:from-[#080e1a]/50 dark:to-[#080e1a]">
        </div>

        <div class="absolute -top-40 -right-40
                    h-[450px] w-[450px]
                    rounded-full bg-blue-600/15
                    blur-[120px]">
        </div>

        <div class="absolute -bottom-40 -left-40
                    h-[400px] w-[400px]
                    rounded-full bg-blue-500/10
                    blur-[120px]">
        </div>

    </div>

    <div class="relative z-10 mx-auto flex min-h-dvh
                max-w-7xl flex-col px-4 sm:px-8">

        <!-- HEADER -->
        <header class="flex items-center justify-between
                       gap-3 py-5 sm:py-7">

            <a href="/" class="flex items-center gap-3">

                <div class="flex size-11 shrink-0 items-center
                            justify-center rounded-2xl
                            text-white
                            ">

                    <img src="<?= e($favicon) ?>" alt="<?= e($favicon) ?>">

                </div>

                <div>

                    <div class="text-base font-extrabold
                                tracking-tight sm:text-xl">

                        SRV-<span class="text-blue-600
                                         dark:text-blue-400">HIOSAKI</span>

                    </div>

                    <div class="text-[10px] font-medium
                                uppercase tracking-[0.15em]
                                text-slate-500 dark:text-slate-400">

                         <?= e($text) ?>

                    </div>

                </div>

            </a>

            <!-- THEME BUTTON -->
            <button id="themeButton" type="button" aria-label="Alternar tema" class="flex size-11 shrink-0 items-center
                       justify-center rounded-full
                       border border-slate-200
                       bg-white/70 text-slate-600
                       backdrop-blur-xl
                       hover:bg-white
                       active:scale-90
                       dark:border-white/10
                       dark:bg-white/5
                       dark:text-slate-300
                       dark:hover:bg-white/10
                       transition-all duration-200">

                <i class="bi bi-moon-stars text-lg dark:hidden"></i>

                <i class="bi bi-sun text-lg hidden dark:block"></i>

            </button>

        </header>

        <!-- MAIN -->
        <main class="flex flex-1 items-center justify-center py-8">

            <section class="w-full max-w-[550px]
                            animate-appear overflow-hidden
                            rounded-[32px]
                            border border-white/80
                            bg-white/75
                            shadow-2xl shadow-slate-900/5
                            backdrop-blur-2xl
                            dark:border-white/[0.08]
                            dark:bg-[#101a2b]/75
                            dark:shadow-black/20
                            motion-reduce:animate-none">

                <!-- TOP BAR -->
                <div class="flex items-center justify-between
                            gap-3 border-b border-slate-200/70
                            px-5 py-4 sm:px-7
                            dark:border-white/[0.06]">

                    <div class="flex items-center gap-2">

                        <span class="size-2.5 rounded-full bg-red-500"></span>
                        <span class="size-2.5 rounded-full bg-amber-400"></span>
                        <span class="size-2.5 rounded-full bg-emerald-500"></span>

                    </div>

                    

                </div>

                <!-- CONTENT -->
                <div class="px-6 py-9 text-center sm:px-10 sm:py-12">

                    <!-- ERROR ICON -->
                    <div class="relative mx-auto mb-6 <?= e($ColorErro401) ?>
                                flex size-20 items-center
                                justify-center rounded-full
                                border border-blue-500/15
                                bg-blue-500/10
                                text-blue-600
                                dark:text-blue-400">

                        <i class="<?= e($IconErro401) ?>"></i>

                        <div class="absolute -right-1 -bottom-1
                                    flex size-7 items-center
                                    justify-center rounded-full
                                    border-4 border-white
                                    bg-red-500 text-white
                                    dark:border-[#101a2b]">

                            <i class="bi bi-exclamation text-sm"></i>

                        </div>

                    </div>

                    <!-- ERROR CODE -->
                    <div class="select-none bg-gradient-to-b
                                from-blue-500 to-blue-700
                                bg-clip-text text-[90px]
                                font-black leading-none
                                tracking-[-0.08em]
                                text-transparent
                                dark:from-blue-300 dark:to-blue-600
                                sm:text-[120px]">

                        <?= e($ErroCod) ?>

                    </div>

                    <!-- TITLE -->
                    <h1 class="mt-5 text-2xl font-bold
                               tracking-tight sm:text-3xl">

                        <?= e($ErroLabel) ?>

                    </h1>

                    <!-- DESCRIPTION -->
                    <p class="mx-auto mt-4 max-w-sm
                              text-sm leading-relaxed
                              text-slate-500
                              dark:text-slate-400">

                     

                    </p>

                    <!-- STATUS -->
                    <div class="mt-6 inline-flex items-center
                                gap-2 rounded-full
                                border border-red-500/10
                                bg-red-500/[0.07]
                                px-3 py-1.5 text-xs
                                font-medium text-red-600
                                dark:text-red-400">

                        <i class="bi bi-exclamation-circle"></i>

                        <?= e($ErroStatus) ?>

                    </div>

                    <!-- BUTTONS -->
                    <div class="mt-8 grid grid-cols-1
                                gap-3 sm:grid-cols-2">

                        <a href="/login"
            class="bg-blue-600/40 border border-blue-300/30 hover:bg-blue-700/30 px-6 py-3 rounded-3xl transition">
            <i class="bi bi-box-arrow-in-right"></i>
            Login
            </a>
            <button onclick="history.back()"
                    class="px-6 py-3 rounded-3xl bg-red-500/40 hover:bg-red-500/30 border border-white/10 transition-all duration-300 font-semibold">
                <i class="bi bi-arrow-left me-2"></i>
                Voltar
            </button>

                    </div>

                </div>

                <!-- REQUEST INFORMATION -->
                <div class="border-t border-slate-200/70
                            bg-slate-50/50 px-6 py-4
                            dark:border-white/[0.06]
                            dark:bg-black/10">

                    <div class="flex items-center gap-3">

                        <i class="bi bi-terminal
                                  text-slate-400"></i>

                        <div class="min-w-0 flex-1">

                            <div class="text-[10px] font-medium
                                        uppercase tracking-wider
                                        text-slate-400">

                                Endereço solicitado

                            </div>

                            <div id="requestPath" class="truncate font-mono
                                        text-xs text-slate-600
                                        dark:text-slate-400">

                                <?= e(parse_url(
                                    $_SERVER['REQUEST_URI'] ?? '/',
                                    PHP_URL_PATH
                                ) ?: '/') ?>

                            </div>

                        </div>

                        <button type="button" onclick="copyPath(this)" aria-label="Copiar endereço solicitado" class="flex size-9 items-center
                                   justify-center rounded-xl
                                   text-slate-400
                                   hover:bg-slate-200/60
                                   dark:hover:bg-white/10
                                   transition-colors">

                            <i class="bi bi-copy"></i>

                        </button>

                    </div>

                </div>

            </section>

        </main>

    </div>

    <script>
        const root = document.documentElement;
        const themeButton = document.getElementById('themeButton');

        function updateThemeColor() {
            document
                .querySelector('meta[name="theme-color"]')
                .setAttribute(
                    'content',
                    root.classList.contains('dark')
                        ? '#080e1a'
                        : '#f1f5f9'
                );
        }

        themeButton.addEventListener('click', () => {
            const dark = root.classList.toggle('dark');

            try {
                localStorage.setItem(
                    'hiosaki-theme',
                    dark ? 'dark' : 'light'
                );
            } catch (error) { }

            updateThemeColor();
        });

        function goBack() {
            if (
                document.referrer &&
                new URL(document.referrer).origin === location.origin &&
                history.length > 1
            ) {
                history.back();
            } else {
                location.href = '/';
            }
        }

        async function copyPath(button) {
            const path = document
                .getElementById('requestPath')
                .textContent.trim();

            try {
                await navigator.clipboard.writeText(path);

                button.innerHTML = `
                    <i class="bi bi-check-lg text-emerald-500"></i>
                `;

                setTimeout(() => {
                    button.innerHTML = '<i class="bi bi-copy"></i>';
                }, 1800);

            } catch (error) {
                button.innerHTML = `
                    <i class="bi bi-exclamation-circle text-red-500"></i>
                `;
            }
        }

        updateThemeColor();
    </script>

</body>

</html>