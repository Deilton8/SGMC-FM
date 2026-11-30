<?php

declare(strict_types=1);

use App\Core\Auth;
use App\Core\Config;
use App\Core\Container;
use App\Core\Csrf;
use App\Core\Flash;
use App\Modules\Configuracoes\Services\Configuracoes;
use App\Support\Money;

/** Escapa texto para HTML (usar SEMPRE ao imprimir dados). */
function e(mixed $value): string
{
    return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8');
}

function app(string $class): object
{
    return Container::instance()->get($class);
}

/** URL absoluta/relativa da aplicação respeitando subpastas definidas em APP_URL. */
function url(string $path = '/', array $query = []): string
{
    $base = rtrim((string) parse_url((string) Config::get('app.url', ''), PHP_URL_PATH), '/');
    $url = $base . '/' . ltrim($path, '/');
    $filtered = array_filter($query, static fn ($v): bool => $v !== null && $v !== '');

    return $filtered === [] ? $url : $url . '?' . http_build_query($filtered);
}

/** URL de um ficheiro estático com "cache busting" pela data de modificação. */
function asset(string $path): string
{
    $file = PUBLIC_PATH . '/assets/' . ltrim($path, '/');
    $version = is_file($file) ? filemtime($file) : 0;

    return url('/assets/' . ltrim($path, '/')) . '?v=' . $version;
}

function csrf_token(): string
{
    return app(Csrf::class)->token();
}

/** Token CSRF + endereço da página atual (para voltar ao formulário se houver erros, sem depender do Referer). */
function csrf_field(): string
{
    $voltar = (string) ($_SERVER['REQUEST_URI'] ?? '');

    return '<input type="hidden" name="_token" value="' . e(csrf_token()) . '">'
        . ($voltar !== '' ? '<input type="hidden" name="_voltar" value="' . e($voltar) . '">' : '');
}

function flash(): Flash
{
    return app(Flash::class);
}

/** Valor antigo de um campo (após erro de validação) ou o valor por omissão. */
function old(string $field, mixed $default = ''): mixed
{
    return flash()->old($field, $default);
}

function field_error(string $field): ?string
{
    return flash()->error($field);
}

/** Atributos ARIA + mensagem de erro de um campo, para acessibilidade. */
function aria_invalid(string $field): string
{
    return field_error($field) !== null ? ' aria-invalid="true" aria-describedby="erro-' . e($field) . '"' : '';
}

function field_error_html(string $field): string
{
    $message = field_error($field);

    return $message === null ? '' : '<p class="campo__erro" id="erro-' . e($field) . '">' . e($message) . '</p>';
}

function auth_user(): ?array
{
    return app(Auth::class)->user();
}

function is_admin(): bool
{
    return app(Auth::class)->isAdmin();
}

function money(string|int|float|null $value): string
{
    return Money::format($value, setting('moeda', 'MZN'));
}

function setting(string $key, mixed $default = null): mixed
{
    return app(Configuracoes::class)->get($key, $default);
}

/** Data Y-m-d (ou Y-m-d H:i:s) para DD/MM/AAAA. */
function date_br(?string $value): string
{
    if ($value === null || $value === '' || str_starts_with($value, '0000')) {
        return '—';
    }
    $time = strtotime($value);

    return $time === false ? '—' : date('d/m/Y', $time);
}

function datetime_br(?string $value): string
{
    if ($value === null || $value === '' || str_starts_with($value, '0000')) {
        return '—';
    }
    $time = strtotime($value);

    return $time === false ? '—' : date('d/m/Y H:i', $time);
}

function selected(mixed $current, mixed $option): string
{
    return (string) $current === (string) $option ? ' selected' : '';
}

function checked(bool $condition): string
{
    return $condition ? ' checked' : '';
}

/** Selo de estado com texto (nunca depende só da cor). */
function badge(string $state): string
{
    $slug = strtolower(strtr($state, [' ' => '-', 'í' => 'i', 'ã' => 'a', 'á' => 'a', 'é' => 'e', 'ç' => 'c', 'ú' => 'u', 'õ' => 'o', 'ô' => 'o', 'â' => 'a']));

    return '<span class="selo selo--' . e($slug) . '">' . e($state) . '</span>';
}

/** Ícone SVG inline (definidos no sprite do layout). */
function icon(string $name): string
{
    return '<svg class="icone" aria-hidden="true" focusable="false"><use href="#i-' . e($name) . '"/></svg>';
}

/** Link "wa.me" com mensagem pré-preenchida (sem necessidade de gateway). */
function whatsapp_link(?string $phone, string $message): ?string
{
    $digits = preg_replace('/\D/', '', (string) $phone) ?? '';
    if ($digits === '') {
        return null;
    }
    if (strlen($digits) === 9) {
        $digits = '258' . $digits;
    }

    return 'https://wa.me/' . $digits . '?text=' . rawurlencode($message);
}
