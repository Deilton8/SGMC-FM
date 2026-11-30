<?php
/**
 * Campo de formulário acessível (rótulo associado, ajuda e erro ligados por aria-describedby).
 *
 * @var string $nome        name/id do campo
 * @var string $rotulo      texto do rótulo
 * @var string $tipo        text|email|tel|number|date|password|textarea|select (por omissão: text)
 * @var mixed  $valor       valor por omissão (o valor antigo do formulário tem prioridade)
 * @var bool   $obrigatorio
 * @var string|null $ajuda
 * @var array<string, scalar> $atributos  atributos HTML extra (ex.: ['step' => '0.01', 'min' => '0'])
 * @var array<string, string> $opcoes     para select: valor => texto
 * @var string $classe      classe extra no contentor
 */
$tipo = $tipo ?? 'text';
$obrigatorio = $obrigatorio ?? false;
$atributos = $atributos ?? [];
$valorAtual = old($nome, $valor ?? '');
$id = 'f-' . $nome;
$ajuda = $ajuda ?? null;
$erro = field_error($nome);
$descritores = trim(($ajuda !== null ? 'ajuda-' . $nome . ' ' : '') . ($erro !== null ? 'erro-' . $nome : ''));
$extra = '';
foreach ($atributos as $chave => $v) {
    $extra .= ' ' . e($chave) . '="' . e($v) . '"';
}
$comum = ' id="' . e($id) . '" name="' . e($nome) . '"'
    . ($obrigatorio ? ' required' : '')
    . ($erro !== null ? ' aria-invalid="true"' : '')
    . ($descritores !== '' ? ' aria-describedby="' . e($descritores) . '"' : '')
    . $extra;
?>
<div class="campo<?= isset($classe) ? ' ' . e($classe) : '' ?>">
    <label for="<?= e($id) ?>"><?= e($rotulo) ?><?php if ($obrigatorio): ?> <span class="campo__obrigatorio">(obrigatório)</span><?php endif; ?></label>
    <?php if ($tipo === 'select'): ?>
        <select<?= $comum ?>>
            <?php foreach (($opcoes ?? []) as $v => $texto): ?>
                <option value="<?= e($v) ?>"<?= selected($valorAtual, $v) ?>><?= e($texto) ?></option>
            <?php endforeach; ?>
        </select>
    <?php elseif ($tipo === 'textarea'): ?>
        <textarea rows="<?= (int) ($linhas ?? 3) ?>"<?= $comum ?>><?= e($valorAtual) ?></textarea>
    <?php else: ?>
        <input type="<?= e($tipo) ?>" value="<?= $tipo === 'password' ? '' : e($valorAtual) ?>"<?= $comum ?>>
    <?php endif; ?>
    <?php if ($ajuda !== null): ?><p class="campo__ajuda" id="ajuda-<?= e($nome) ?>"><?= e($ajuda) ?></p><?php endif; ?>
    <?= field_error_html($nome) ?>
</div>
