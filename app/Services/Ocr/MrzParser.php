<?php

namespace App\Services\Ocr;

/**
 * Lê a zona de leitura óptica (MRZ, 2 linhas de 44 caracteres) de um passaporte.
 *
 * A MRZ tem dígitos de controlo (norma ICAO 9303, pesos 7-3-1): um valor lido só é dado como fiável se o
 * seu dígito de controlo conferir. Em fotografias reais o início de cada linha perde-se muitas vezes; por isso
 * o leitor aproveita o que conseguir validar (datas, nome próprio) e diz o que ficou por validar.
 */
final class MrzParser
{
    /**
     * @param  list<string>  $lineTexts  texto das linhas lidas pelo OCR
     * @return array{given: ?string, surname: ?string, surname_complete: bool, number: ?string, number_valid: bool, nationality: ?string, birth: ?string, expiry: ?string, expiry_valid: bool}|null
     */
    public static function parse(array $lineTexts): ?array
    {
        $names = null;
        $data = null;

        foreach ($lineTexts as $text) {
            $line = self::clean($text);

            if ($names === null && ($found = self::parseNames($line)) !== null) {
                $names = $found;
            }

            if ($data === null && ($found = self::parseData($line)) !== null) {
                $data = $found;
            }
        }

        if ($names === null && $data === null) {
            return null;
        }

        return [
            'given' => $names['given'] ?? null,
            'surname' => $names['surname'] ?? null,
            'surname_complete' => $names['complete'] ?? false,
            'number' => $data['number'] ?? null,
            'number_valid' => $data['number_valid'] ?? false,
            'nationality' => $data['nationality'] ?? null,
            'birth' => $data['birth'] ?? null,
            'expiry' => $data['expiry'] ?? null,
            'expiry_valid' => $data['expiry_valid'] ?? false,
        ];
    }

    /** Dígito de controlo ICAO: pesos 7, 3, 1; algarismos valem o que são, A-Z valem 10-35 e «<» vale 0. */
    public static function checkDigit(string $field): int
    {
        $weights = [7, 3, 1];
        $sum = 0;

        foreach (str_split($field) as $i => $char) {
            $value = ctype_digit($char) ? (int) $char : ($char === '<' ? 0 : ord($char) - 55);
            $sum += $value * $weights[$i % 3];
        }

        return $sum % 10;
    }

    private static function clean(string $text): string
    {
        $line = strtoupper((string) preg_replace('/[^A-Za-z0-9<]/', '', $text));

        // O OCR lê muitas vezes «<» como K, X, S ou C quando está isolado entre outros «<».
        return (string) preg_replace('/(?<=<)[KXSC](?=<)/', '<', $line);
    }

    /** Linha 1: [P<AGO]APELIDO<<NOME<PROPRIO<<<<... */
    private static function parseNames(string $line): ?array
    {
        if (substr_count($line, '<') < 5 || ! preg_match('/^([A-Z0-9<]*?)<<([A-Z<]+)$/', rtrim($line, '<').'<', $m)) {
            return null;
        }

        $given = array_values(array_filter(explode('<', $m[2]), fn ($t) => strlen($t) >= 2));

        if ($given === []) {
            return null;
        }

        // Início completo: P + tipo + código do país (PNAGO, P<AGO). Se faltar, o apelido pode estar truncado.
        $complete = (bool) preg_match('/^P[A-Z<][A-Z]{3}[A-Z]/', $m[1]);
        $surname = (string) preg_replace('/^P[A-Z<][A-Z]{3}/', '', $m[1]);
        $surname = trim(str_replace('<', ' ', $surname));

        return [
            'given' => implode(' ', $given),
            'surname' => $surname !== '' ? $surname : null,
            'complete' => $complete && $surname !== '',
        ];
    }

    /** Linha 2: NÚMERO(9) c PAÍS(3) NASC(6) c SEXO VALIDADE(6) c ... */
    private static function parseData(string $line): ?array
    {
        // Em campos numéricos o OCR troca O por 0 e I por 1.
        $digits = strtr($line, ['O' => '0', 'I' => '1']);

        $birth = $expiry = $number = $nationality = null;
        $expiryValid = $birthValid = $numberValid = false;
        $offset = null;

        if (preg_match('/(\d{6})(\d)([MF<])(\d{6})(\d)/', $digits, $m, PREG_OFFSET_CAPTURE)) {
            $birthValid = self::checkDigit($m[1][0]) === (int) $m[2][0];
            $expiryValid = self::checkDigit($m[4][0]) === (int) $m[5][0];
            $offset = $m[0][1];

            $birth = $birthValid ? self::date($m[1][0], true) : null;
            $expiry = $expiryValid ? self::date($m[4][0], false) : null;
        }

        // Início da linha conservado: NÚMERO(9) c [PAÍS(3)]. O número vale se o seu dígito de controlo conferir
        // (campo de 9 caracteres com 1 ou 2 letras e pelo menos 6 algarismos, preenchido com «<»).
        if (preg_match('/^([A-Z][A-Z0-9<]{8})(\d)/', $line, $n)
            && preg_match_all('/\d/', $n[1]) >= 6
            && self::checkDigit($n[1]) === (int) $n[2]) {
            $number = rtrim($n[1], '<');
            $numberValid = true;
        }

        if ($offset !== null && $offset >= 3 && preg_match('/([A-Z]{3})$/', substr($line, 0, $offset), $c)) {
            $nationality = $c[1];
        }

        // Só se aceita a linha se algo conferir com o seu dígito de controlo.
        if (! $expiryValid && ! $birthValid && ! $numberValid) {
            return null;
        }

        return [
            'number' => $number,
            'number_valid' => $numberValid,
            'nationality' => $nationality,
            'birth' => $birth,
            'expiry' => $expiry,
            'expiry_valid' => $expiryValid,
        ];
    }

    /** AAMMDD para aaaa-mm-dd. A validade é sempre do século actual; o nascimento é do passado. */
    private static function date(string $yymmdd, bool $birth): ?string
    {
        [$yy, $mm, $dd] = [(int) substr($yymmdd, 0, 2), (int) substr($yymmdd, 2, 2), (int) substr($yymmdd, 4, 2)];
        $year = 2000 + $yy;

        if ($birth && $year > (int) date('Y')) {
            $year -= 100;
        }

        return checkdate($mm, $dd, $year) ? sprintf('%04d-%02d-%02d', $year, $mm, $dd) : null;
    }
}
