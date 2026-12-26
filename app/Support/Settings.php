<?php

namespace App\Support;

use App\Models\Setting;
use App\Models\User;
use Illuminate\Support\Facades\Cache;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Throwable;

/**
 * Definições alteráveis no painel (config/settings.php).
 *
 * Guarda-se apenas a diferença em relação ao valor por omissão do ficheiro de configuração; no arranque, os valores
 * guardados são aplicados ao próprio `config()`, por isso todo o código existente (config('recovery.collect_days'))
 * passa a usá-los sem alterações. A lista de valores guardados fica em cache e é limpa em cada alteração.
 */
class Settings
{
    public const CACHE_KEY = 'findster.settings';

    /** @return array<string, array<string, mixed>> */
    public function definitions(): array
    {
        return config('settings.definitions');
    }

    /** Aplica ao config() os valores guardados. Chamado no arranque; se a tabela ainda não existe, não faz nada. */
    public function apply(): void
    {
        $this->rememberDefaults();

        foreach ($this->stored() as $key => $value) {
            if (isset($this->definitions()[$key])) {
                config([$key => $this->cast($key, $value)]);
            }
        }
    }

    /** Valor por omissão (o do ficheiro de configuração, antes de qualquer alteração). */
    public function default(string $key): mixed
    {
        return $this->rememberDefaults()[$key] ?? null;
    }

    public function value(string $key): mixed
    {
        return $this->cast($key, config($key));
    }

    /**
     * Altera várias definições de uma vez; um valor `null` repõe o valor por omissão.
     * Valida os limites de cada uma e as regras entre elas, e só grava se tudo estiver certo.
     *
     * @param  array<string, mixed>  $changes
     * @return array<string, array{before: mixed, after: mixed}> o que mudou de facto
     */
    public function update(array $changes, ?User $actor = null): array
    {
        $definitions = $this->definitions();
        $errors = [];
        $new = [];

        foreach ($changes as $key => $value) {
            if (! isset($definitions[$key])) {
                $errors["values.{$key}"] = ['Esta definição não existe ou não pode ser alterada.'];

                continue;
            }

            if ($value === null) {
                $new[$key] = null;

                continue;
            }

            [$ok, $cast, $message] = $this->validateValue($definitions[$key], $value);

            if ($ok) {
                $new[$key] = $cast;
            } else {
                $errors["values.{$key}"] = [$message];
            }
        }

        $final = fn (string $key) => array_key_exists($key, $new) ? ($new[$key] ?? $this->default($key)) : $this->value($key);

        // Regras entre definições: o erro aparece em cada campo que a pessoa alterou e que faz parte da regra.
        foreach ($this->violatedRules($final) as [$keys, $message]) {
            foreach ($keys as $key) {
                if (array_key_exists($key, $new)) {
                    $errors["values.{$key}"][] = $message;
                }
            }
        }

        if ($errors !== []) {
            throw ValidationException::withMessages($errors);
        }

        $changed = [];

        DB::transaction(function () use ($new, $actor, &$changed) {
            foreach ($new as $key => $value) {
                $before = $this->value($key);
                $after = $value ?? $this->default($key);

                if ($value === null) {
                    Setting::query()->where('key', $key)->delete();
                } elseif ($this->same($value, $this->default($key))) {
                    Setting::query()->where('key', $key)->delete(); // igual ao valor por omissão: não é uma diferença
                } else {
                    Setting::query()->updateOrCreate(['key' => $key], ['value' => $value, 'updated_by_id' => $actor?->id]);
                }

                if (! $this->same($before, $after)) {
                    $changed[$key] = ['before' => $before, 'after' => $after];
                }
            }
        });

        Cache::forget(self::CACHE_KEY);

        // Já vale neste pedido (nos seguintes, vem do arranque).
        foreach ($new as $key => $value) {
            config([$key => $value ?? $this->default($key)]);
        }

        return $changed;
    }

    /** Repõe os valores por omissão (todos, ou só as chaves indicadas). @param  list<string>|null  $keys */
    public function reset(?array $keys = null, ?User $actor = null): array
    {
        $keys ??= array_keys($this->stored());

        return $this->update(array_fill_keys($keys, null), $actor);
    }

    /**
     * Para o ecrã: todas as definições, agrupadas, com o valor actual e o valor por omissão.
     *
     * @return list<array<string, mixed>>
     */
    public function grouped(): array
    {
        $groups = [];

        foreach (config('settings.groups') as $group => $label) {
            $items = [];

            foreach ($this->definitions() as $key => $definition) {
                if ($definition['group'] !== $group) {
                    continue;
                }

                $value = $this->value($key);
                $default = $this->default($key);

                $items[] = [
                    'key' => $key,
                    'label' => $definition['label'],
                    'description' => $definition['description'],
                    'type' => $definition['type'],
                    'unit' => $definition['unit'] ?? null,
                    'min' => $definition['min'] ?? null,
                    'max' => $definition['max'] ?? null,
                    'value' => $value,
                    'default' => $default,
                    'is_default' => $this->same($value, $default),
                ];
            }

            $groups[] = ['key' => $group, 'label' => $label, 'items' => $items];
        }

        return $groups;
    }

    // ----- Interno -----

    /** @return array<string, mixed> valores guardados (da cache ou da base de dados) */
    public function stored(): array
    {
        try {
            return Cache::rememberForever(self::CACHE_KEY, fn () => Setting::query()->get()->pluck('value', 'key')->all());
        } catch (Throwable) {
            return []; // por exemplo, a tabela ainda não existe (antes de correr as migrações)
        }
    }

    /** Guarda uma vez por aplicação os valores por omissão, antes de qualquer alteração. @return array<string, mixed> */
    private function rememberDefaults(): array
    {
        if (! app()->bound('settings.defaults')) {
            $defaults = [];

            foreach ($this->definitions() as $key => $definition) {
                $defaults[$key] = $this->cast($key, config($key));
            }

            app()->instance('settings.defaults', $defaults);
        }

        return app('settings.defaults');
    }

    private function cast(string $key, mixed $value): mixed
    {
        return match ($this->definitions()[$key]['type'] ?? null) {
            'int' => (int) $value,
            'float' => (float) $value,
            'bool' => (bool) $value,
            default => $value,
        };
    }

    private function same(mixed $a, mixed $b): bool
    {
        return $a === $b || (is_numeric($a) && is_numeric($b) && (float) $a === (float) $b);
    }

    /** @return array{0: bool, 1: mixed, 2: string} ok, valor convertido, mensagem de erro */
    private function validateValue(array $definition, mixed $value): array
    {
        $min = $definition['min'] ?? null;
        $max = $definition['max'] ?? null;
        $range = $min !== null ? " entre {$min} e {$max}" : '';

        switch ($definition['type']) {
            case 'bool':
                $bool = is_bool($value) ? $value : filter_var($value, FILTER_VALIDATE_BOOLEAN, FILTER_NULL_ON_FAILURE);

                return $bool === null ? [false, null, 'Indique verdadeiro ou falso.'] : [true, $bool, ''];

            case 'int':
                $int = is_bool($value) || is_array($value) ? false : filter_var($value, FILTER_VALIDATE_INT);

                if ($int === false) {
                    return [false, null, "Indique um número inteiro{$range}."];
                }

                break;

            default: // float
                $int = is_numeric($value) && ! is_bool($value) ? (float) $value : false;

                if ($int === false) {
                    return [false, null, "Indique um número{$range}."];
                }
        }

        if (($min !== null && $int < $min) || ($max !== null && $int > $max)) {
            return [false, null, "O valor tem de estar{$range}."];
        }

        return [true, $int, ''];
    }

    /**
     * Regras que ligam várias definições e estão a ser violadas. @param  callable(string): mixed  $final  valor final de cada chave
     *
     * @return list<array{0: list<string>, 1: string}> [chaves envolvidas, mensagem]
     */
    private function violatedRules(callable $final): array
    {
        $violated = [];
        [$forte, $provavel, $fraca] = [$final('matching.thresholds.forte'), $final('matching.thresholds.provavel'), $final('matching.thresholds.fraca')];

        if ($forte <= $provavel) {
            $violated[] = [['matching.thresholds.forte', 'matching.thresholds.provavel'], 'O limiar «forte» tem de ser maior do que o «provável».'];
        }

        if ($provavel <= $fraca) {
            $violated[] = [['matching.thresholds.provavel', 'matching.thresholds.fraca'], 'O limiar «provável» tem de ser maior do que o «fraca».'];
        }

        // Com um número exacto a pontuação mínima é o peso do número: se ficar abaixo de «fraca», nada corresponde.
        if ($final('matching.weights.identifier') < $fraca) {
            $violated[] = [['matching.weights.identifier', 'matching.thresholds.fraca'], 'O peso do número tem de ser pelo menos o limiar «fraca»; senão nenhuma correspondência seria guardada.'];
        }

        return $violated;
    }
}
