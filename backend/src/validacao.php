<?php

/*
 * Validadores reutilizáveis. Cada função lê um campo de $fonte
 * (normalmente $_POST), normaliza, valida e, em caso de problema, acrescenta
 * uma mensagem em $erros (indexada pelo nome do campo).
 *
 * Tamanhos máximos = tamanhos das colunas (db/migrations/0001), contados em
 * caracteres (mb_strlen), não em bytes.
 *
 * Validações que dependem do banco (data >= data_saldo_inicial, categoria
 * ativa e do mesmo tipo) ficam nos casos de uso da T4.
 */

declare(strict_types=1);

defined('APP_INICIADA') || exit;

/**
 * Senha: mínimo de 10 caracteres em todo ponto de
 * definição (tela e CLI), sem trim; máximo de 72 BYTES sempre, porque no
 * fallback para bcrypt o excedente seria ignorado em silêncio (e a mesma
 * regra vale com Argon2id, para a senha continuar válida se o servidor
 * trocar de algoritmo).
 */
const SENHA_MIN_CARACTERES = 10;
const SENHA_MAX_BYTES = 72;

/**
 * Senhas óbvias recusadas na definição (comparação sem diferenciar
 * maiúsculas). Inclui a senha PÚBLICA do usuário demo: ela nunca pode ser
 * usada numa instalação de cliente.
 */
const SENHAS_OBVIAS = [
    'demo123456', '1234567890', '0123456789', '12345678910', '0987654321',
    'senha12345', 'senha123456', 'senhasenha', 'password123', 'password1234',
    'qwertyuiop', 'asdfghjkl1', 'abcdefghij', 'abc1234567', 'admin12345',
    'administrador', 'mudar12345', 'trocar1234', 'financeiro', 'financeiro123',
    'iloveyou12', '1q2w3e4r5t', 'qwerty1234',
];

/** Tamanhos das colunas (migration 0001). */
const USUARIO_NOME_MAX = 100;
const USUARIO_EMAIL_MAX = 254;

/**
 * Valor bruto do campo como string. Ausente = ''. Array/objeto ou UTF-8
 * inválido = null (entrada malformada).
 *
 * @param array<string, mixed> $fonte
 */
function campo_bruto(array $fonte, string $campo): ?string
{
    if (!array_key_exists($campo, $fonte)) {
        return '';
    }
    $valor = $fonte[$campo];
    if (!is_string($valor)) {
        return null;
    }
    if (!mb_check_encoding($valor, 'UTF-8')) {
        return null;
    }
    return $valor;
}

/**
 * Indica se o texto contém caracteres de controle (U+0000 a U+001F e U+007F,
 * o que inclui tabulação e quebra de linha). Os campos de texto são de uma
 * linha, então nenhum deles é aceito.
 */
function texto_tem_controle(string $texto): bool
{
    return preg_match('/[\x00-\x1F\x7F]/u', $texto) === 1;
}

/**
 * @param array<string, mixed>  $fonte
 * @param array<string, string> $erros
 */
function validar_texto(array $fonte, string $campo, string $rotulo, int $max, bool $obrigatorio, array &$erros): ?string
{
    $bruto = campo_bruto($fonte, $campo);
    if ($bruto === null) {
        $erros[$campo] = "{$rotulo}: valor inválido.";
        return null;
    }
    $valor = trim($bruto);
    if ($valor === '') {
        if ($obrigatorio) {
            $erros[$campo] = "{$rotulo} é obrigatório.";
        }
        return null;
    }
    if (texto_tem_controle($valor)) {
        $erros[$campo] = "{$rotulo} contém caracteres não permitidos.";
        return null;
    }
    if (mb_strlen($valor, 'UTF-8') > $max) {
        $erros[$campo] = "{$rotulo} deve ter no máximo {$max} caracteres.";
        return null;
    }
    return $valor;
}

/**
 * E-mail normalizado (trim + minúsculas). Máximo 254 caracteres.
 *
 * @param array<string, mixed>  $fonte
 * @param array<string, string> $erros
 */
function validar_email(array $fonte, string $campo, string $rotulo, array &$erros): ?string
{
    $valor = validar_texto($fonte, $campo, $rotulo, USUARIO_EMAIL_MAX, true, $erros);
    if ($valor === null) {
        return null;
    }
    $valor = mb_strtolower($valor, 'UTF-8');
    if (filter_var($valor, FILTER_VALIDATE_EMAIL) === false) {
        $erros[$campo] = "{$rotulo}: informe um e-mail válido.";
        return null;
    }
    return $valor;
}

/**
 * Inteiro em [$min, $max]. Aceita só dígitos (sem sinal, decimal ou
 * notação científica).
 *
 * @param array<string, mixed>  $fonte
 * @param array<string, string> $erros
 */
function validar_inteiro(array $fonte, string $campo, string $rotulo, int $min, int $max, array &$erros): ?int
{
    $bruto = campo_bruto($fonte, $campo);
    $valor = $bruto === null ? '': trim($bruto);
    if ($valor === '') {
        $erros[$campo] = "{$rotulo} é obrigatório.";
        return null;
    }
    if (!preg_match('/^\d{1,10}$/', $valor)) {
        $erros[$campo] = "{$rotulo} deve ser um número inteiro.";
        return null;
    }
    $numero = (int) $valor;
    if ($numero < $min || $numero > $max) {
        $erros[$campo] = "{$rotulo} deve estar entre {$min} e {$max}.";
        return null;
    }
    return $numero;
}

/**
 * Valor em dinheiro maior que zero, em centavos.
 *
 * @param array<string, mixed>  $fonte
 * @param array<string, string> $erros
 */
function validar_valor(array $fonte, string $campo, string $rotulo, array &$erros): ?int
{
    $bruto = campo_bruto($fonte, $campo);
    $texto = $bruto === null ? '': trim($bruto);
    if ($texto === '') {
        $erros[$campo] = "{$rotulo} é obrigatório.";
        return null;
    }
    if (str_starts_with($texto, '-')) {
        $erros[$campo] = "{$rotulo} deve ser maior que zero (o tipo define se é entrada ou despesa).";
        return null;
    }
    $centavos = valor_br_para_centavos($texto);
    if ($centavos === null) {
        $erros[$campo] = preg_match('/[,.]\d{3,}$/', $texto) && !preg_match('/^\d{1,3}(\.\d{3})+$/', $texto)
            ? "{$rotulo}: use no máximo 2 casas decimais."
: "{$rotulo}: informe um valor válido, até 9.999.999.999,99 (ex.: 1.234,56).";
        return null;
    }
    if ($centavos <= 0) {
        $erros[$campo] = "{$rotulo} deve ser maior que zero.";
        return null;
    }
    return $centavos;
}

/**
 * Problema da senha candidata, ou null se ela atende à política.
 * Mensagens nunca repetem a senha.
 */
function problema_da_senha(string $senha, ?string $email = null): ?string
{
    if ($senha === '') {
        return 'Senha é obrigatória.';
    }
    if (!mb_check_encoding($senha, 'UTF-8')) {
        return 'A senha contém caracteres inválidos.';
    }
    if (mb_strlen($senha, 'UTF-8') < SENHA_MIN_CARACTERES) {
        return 'A senha deve ter pelo menos '. SENHA_MIN_CARACTERES. ' caracteres.';
    }
    if (strlen($senha) > SENHA_MAX_BYTES) {
        return 'A senha é longa demais (máximo de '. SENHA_MAX_BYTES. ' bytes; letras acentuadas contam 2).';
    }
    $minuscula = mb_strtolower($senha, 'UTF-8');
    if ($email !== null && $email !== '') {
        $emailMin = mb_strtolower(trim($email), 'UTF-8');
        $usuario = explode('@', $emailMin, 2)[0];
        if ($minuscula === $emailMin || $minuscula === $usuario) {
            return 'A senha não pode ser igual ao e-mail.';
        }
    }
    if (in_array($minuscula, SENHAS_OBVIAS, true) || preg_match('/^(.)\1+$/us', $senha) === 1) {
        return 'Essa senha é fácil demais de adivinhar. Escolha outra.';
    }
    return null;
}

/**
 * Senha nova vinda de formulário: sem trim; política de problema_da_senha().
 *
 * @param array<string, mixed>  $fonte
 * @param array<string, string> $erros
 */
function validar_senha_nova(array $fonte, string $campo, ?string $email, array &$erros): ?string
{
    $valor = campo_bruto($fonte, $campo);
    if ($valor === null) {
        $erros[$campo] = 'A senha contém caracteres inválidos.';
        return null;
    }
    $problema = problema_da_senha($valor, $email);
    if ($problema !== null) {
        $erros[$campo] = $problema;
        return null;
    }
    return $valor;
}

/**
 * Valores digitados para reexibir no formulário após erro (nunca a senha).
 *
 * @param array<string, mixed> $fonte
 * @param list<string>         $campos
 * @return array<string, string>
 */
function valores_digitados(array $fonte, array $campos): array
{
    $valores = [];
    foreach ($campos as $campo) {
        $bruto = campo_bruto($fonte, $campo);
        $valores[$campo] = $bruto === null ? '': trim($bruto);
    }
    return $valores;
}

/**
 * Junta os erros numa mensagem.
 *
 * @param array<string, string> $erros
 * @return array{tipo: string, texto: list<string>}
 */
function mensagem_de_erros(array $erros): array
{
    return ['tipo' => 'error', 'texto' => array_values($erros)];
}
