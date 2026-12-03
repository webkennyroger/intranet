<?php

namespace App\Services;

use App\Models\ActivityLog;
use App\Models\BirthdayBanner;
use App\Models\CouncilProcess;
use Carbon\CarbonImmutable;
use Carbon\Exceptions\InvalidFormatException;
use DateTimeInterface;
use Illuminate\Support\Facades\Auth;

/**
 * Serviço central para registrar o histórico de ações (criação, edição,
 * ativação/desativação, exclusão) feitas pelos usuários sobre os modelos
 * do sistema, alimentando a tela de Histórico de Atividades.
 */
class ActivityLogger
{
    private const DATE_FORMAT = 'Y-m-d';

    private const DATETIME_FORMAT = 'Y-m-d H:i:s';

    /** Máximo de caracteres de cada valor (antigo ou novo) gravado em `changes`. */
    private const MAX_VALUE_LENGTH = 500;

    public static function log(string $action, string $description, ?object $subject = null, ?array $changes = null): ActivityLog
    {
        return ActivityLog::create([
            'action' => $action,
            'description' => $description,
            'subject_type' => $subject ? get_class($subject) : null,
            'subject_id' => $subject?->id,
            'user_id' => Auth::id(),
            'changes' => $changes,
        ]);
    }

    public static function created(object $subject, ?string $description = null): ActivityLog
    {
        return self::log('created', $description ?? self::defaultDescription($subject, 'criado(a)'), $subject);
    }

    /**
     * @param  array<string, array{old: mixed, new: mixed}>  $changes
     */
    public static function updated(object $subject, array $changes, ?string $description = null): ActivityLog
    {
        return self::log('updated', $description ?? self::defaultDescription($subject, 'atualizado(a)'), $subject, self::truncateLongValues($changes));
    }

    /**
     * Texto longo (o corpo HTML de um artigo, por exemplo) gravado inteiro, o
     * antigo e o novo, a cada edição incharia a tabela do histórico. Aqui cada
     * texto passa a ter no máximo MAX_VALUE_LENGTH caracteres, seguidos do
     * tamanho original: a edição continua aparecendo no histórico, e uma
     * mudança depois do trecho guardado ainda se nota pela diferença de tamanho.
     * O campo que não é texto (data, número, lista) passa como veio.
     *
     * @param  array<string, mixed>  $changes
     * @return array<string, mixed>
     */
    public static function truncateLongValues(array $changes): array
    {
        $truncate = fn (mixed $value): mixed => is_string($value) && mb_strlen($value) > self::MAX_VALUE_LENGTH
            ? mb_substr($value, 0, self::MAX_VALUE_LENGTH).'… [texto cortado: '.number_format(mb_strlen($value), 0, ',', '.').' caracteres no total]'
            : $value;

        foreach ($changes as $field => $change) {
            $changes[$field] = is_array($change) && array_key_exists('old', $change) && array_key_exists('new', $change)
                ? ['old' => $truncate($change['old']), 'new' => $truncate($change['new'])] + $change
                : $truncate($change);
        }

        return $changes;
    }

    public static function activated(object $subject, ?string $description = null): ActivityLog
    {
        return self::log('activated', $description ?? self::defaultDescription($subject, 'ativado(a)'), $subject);
    }

    public static function deactivated(object $subject, ?string $description = null): ActivityLog
    {
        return self::log('deactivated', $description ?? self::defaultDescription($subject, 'desativado(a)'), $subject);
    }

    public static function deleted(object $subject, ?string $description = null): ActivityLog
    {
        return self::log('deleted', $description ?? self::defaultDescription($subject, 'excluído(a)'), $subject);
    }

    /**
     * Compara os dados novos com os valores atuais do model (comparação
     * fraca, `!=`, para não marcar como alterado algo como '1' vs 1) e
     * retorna só os campos que de fato mudaram, prontos para o `changes` do log.
     *
     * Datas são comparadas como texto, no formato do valor novo: o model devolve
     * um Carbon e o formulário um texto ("1990-05-17", ou "2026-11-10T09:00" do
     * campo datetime-local), e comparar os dois direto marcaria toda edição como
     * "data alterada". O valor antigo também vai para o log nesse formato: um
     * objeto Carbon nunca é gravado.
     *
     * @param  array<string, mixed>  $newData
     * @return array<string, array{old: mixed, new: mixed}>
     */
    public static function diff(object $subject, array $newData): array
    {
        $changes = [];

        foreach ($newData as $key => $newValue) {
            $oldValue = $subject->{$key} ?? null;

            if ($oldValue instanceof DateTimeInterface || $newValue instanceof DateTimeInterface) {
                [$oldValue, $newValue] = self::alignDates($oldValue, $newValue);
            }

            if ($oldValue != $newValue) {
                $changes[$key] = ['old' => $oldValue, 'new' => $newValue];
            }
        }

        return $changes;
    }

    /**
     * Põe o valor antigo e o novo, quando um deles é data, no mesmo formato:
     * só a data se o valor novo é um texto "AAAA-MM-DD", data e hora nos demais casos.
     *
     * @return array{0: mixed, 1: mixed}
     */
    private static function alignDates(mixed $oldValue, mixed $newValue): array
    {
        $format = is_string($newValue) && preg_match('/^\d{4}-\d{2}-\d{2}$/', $newValue) === 1
            ? self::DATE_FORMAT
            : self::DATETIME_FORMAT;

        return [self::formatDate($oldValue, $format), self::formatDate($newValue, $format)];
    }

    /**
     * Escreve a data no fuso do app, no formato pedido. Texto de data e hora
     * ("2026-11-10T09:00") é interpretado e reescrito igual; qualquer outro
     * valor (inclusive texto que não é uma data) volta como veio.
     */
    private static function formatDate(mixed $value, string $format): mixed
    {
        if ($value instanceof DateTimeInterface) {
            return CarbonImmutable::instance($value)->setTimezone(config('app.timezone'))->format($format);
        }

        if ($format === self::DATETIME_FORMAT && is_string($value) && preg_match('/^\d{4}-\d{2}-\d{2}[ T]\d{2}:\d{2}/', $value) === 1) {
            try {
                return CarbonImmutable::parse($value)->setTimezone(config('app.timezone'))->format($format);
            } catch (InvalidFormatException) {
                return $value;
            }
        }

        return $value;
    }

    private static function defaultDescription(object $subject, string $verb): string
    {
        $label = ActivityLog::make(['subject_type' => get_class($subject)])->subject_label;

        return "{$label} \"".self::subjectName($subject)."\" {$verb}";
    }

    /**
     * Nome legível do assunto para a descrição: o título ou o nome do model; o
     * número do SEI no processo do Conselho e o mês no banner de aniversário,
     * que não têm título nem nome; e "#id" se nada servir.
     */
    private static function subjectName(object $subject): string
    {
        $name = match (true) {
            $subject instanceof CouncilProcess => $subject->sei_number,
            $subject instanceof BirthdayBanner => $subject->monthName(),
            default => $subject->title ?? $subject->name ?? null,
        };

        return filled($name) ? (string) $name : "#{$subject->id}";
    }
}
