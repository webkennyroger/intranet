<?php

namespace App\Models;

use Carbon\Exceptions\InvalidFormatException;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\MorphTo;
use Illuminate\Support\Carbon;
use Spatie\Permission\Models\Role;

/**
 * Registro de uma ação (criação, atualização, ativação/desativação ou
 * exclusão) feita por um usuário sobre outro model, usado para montar a
 * tela de Histórico de Atividades com rótulos, ícones e o diff de campos alterados.
 */
class ActivityLog extends Model
{
    /**
     * Rótulo de cada tipo de assunto que o histórico registra (classe do model
     * => rótulo): alimenta a coluna "Tipo", o filtro por tipo da tela e o
     * texto padrão de cada registro. Todo model passado ao ActivityLogger
     * precisa estar aqui, senão aparece com o nome da classe em inglês.
     *
     * @var array<class-string, string>
     */
    public const SUBJECT_LABELS = [
        Article::class => 'Mural',
        Document::class => 'Documento',
        DocumentCategory::class => 'Pasta de Documentos',
        ServiceLink::class => 'Serviço',
        PhotoAlbum::class => 'Álbum de Fotos',
        Video::class => 'Vídeo',
        Event::class => 'Evento',
        EventCategory::class => 'Categoria de Evento',
        Training::class => 'Capacitação',
        TrainingCategory::class => 'Categoria de Capacitação',
        Category::class => 'Categoria',
        User::class => 'Usuário',
        Role::class => 'Papel',
        ForumTopic::class => 'Fórum',
        CouncilProcess::class => 'Processo do Conselho',
        BirthdayBanner::class => 'Banner de Aniversário',
    ];

    /**
     * Rótulo em pt-BR de cada campo que as telas do admin registram nas
     * alterações (nome da coluna => rótulo, iguais aos dos formulários). Um
     * campo fora da lista aparece com o nome da coluna, então todo campo
     * novo que uma tela passar ao ActivityLogger::diff() precisa entrar aqui.
     *
     * @var array<string, string>
     */
    public const FIELD_LABELS = [
        'title' => 'Título',
        'name' => 'Nome',
        'email' => 'E-mail',
        'username' => 'Usuário',
        'role' => 'Papel',
        'department' => 'Departamento',
        'birth_date' => 'Data de nascimento',
        'status' => 'Status',
        'is_published' => 'Publicado',
        'is_active' => 'Ativo',
        'url' => 'URL',
        'description' => 'Descrição',
        'excerpt' => 'Resumo',
        'body' => 'Conteúdo',
        'author_id' => 'Autor',
        'cover_color' => 'Cor da capa',
        'cover_icon' => 'Ícone da capa',
        'cover_label' => 'Rótulo da capa',
        'featured_image' => 'Imagem de destaque',
        'custom_fields' => 'Campos personalizados',
        'published_at' => 'Data de publicação',
        'month' => 'Mês',
        'image_path' => 'Imagem',
        'color' => 'Cor',
        'icon' => 'Ícone',
        'order' => 'Ordem',
        'sei_number' => 'Número do processo SEI',
        'subject' => 'Assunto',
        'assigned_to' => 'Relator/Atribuído',
        'interested_party' => 'Interessado',
        'external_url' => 'Link do SEI',
        'document_category_id' => 'Pasta',
        'training_category_id' => 'Pasta',
        'event_category_id' => 'Categoria',
        'file_path' => 'Arquivo',
        'location' => 'Local',
        'starts_at' => 'Início',
        'ends_at' => 'Término',
        'cover_image' => 'Imagem de capa',
        'event_date' => 'Data do evento',
        'permissions' => 'Permissões',
        'links' => 'Links',
        'workload_hours' => 'Carga horária',
    ];

    /**
     * Campos que guardam uma data, mostrados no detalhe como dia/mês/ano
     * (campo => se pode ter hora). Os de data e hora aparecem sem a hora
     * quando o valor registrado não tem uma, como o início da capacitação.
     *
     * @var array<string, bool>
     */
    private const DATE_FIELDS = [
        'birth_date' => false,
        'event_date' => false,
        'starts_at' => true,
        'ends_at' => true,
        'published_at' => true,
    ];

    protected $fillable = [
        'action',
        'description',
        'subject_type',
        'subject_id',
        'user_id',
        'changes',
    ];

    protected function casts(): array
    {
        return [
            'changes' => 'array',
        ];
    }

    public function user(): BelongsTo
    {
        return $this->belongsTo(User::class);
    }

    public function subject(): MorphTo
    {
        return $this->morphTo();
    }

    /**
     * Procura o termo na descrição e no nome do usuário. O termo vale como
     * texto puro: `%`, `_` e o próprio `!` (o caractere de escape) são
     * escapados em vez de agirem como curingas, e os dois LIKEs ficam num
     * grupo só para o OR não escapar dos demais filtros da consulta.
     *
     * @param  Builder<ActivityLog>  $query
     * @return Builder<ActivityLog>
     */
    public function scopeSearch(Builder $query, string $term): Builder
    {
        $like = '%'.str_replace(['!', '%', '_'], ['!!', '!%', '!_'], $term).'%';

        return $query->where(fn (Builder $group): Builder => $group
            ->whereRaw("description like ? escape '!'", [$like])
            ->orWhereHas('user', fn (Builder $user): Builder => $user->whereRaw("name like ? escape '!'", [$like])));
    }

    protected function actionLabel(): Attribute
    {
        return Attribute::make(
            get: fn () => match ($this->action) {
                'created' => 'Criação',
                'updated' => 'Atualização',
                'activated' => 'Ativação',
                'deactivated' => 'Desativação',
                'deleted' => 'Exclusão',
                default => ucfirst($this->action),
            },
        );
    }

    protected function actionIcon(): Attribute
    {
        return Attribute::make(
            get: fn () => match ($this->action) {
                'created' => 'plus',
                'updated' => 'pen',
                'activated' => 'toggle-on',
                'deactivated' => 'toggle-off',
                'deleted' => 'trash',
                default => 'circle-info',
            },
        );
    }

    /**
     * Cor hexadecimal por ação, usada onde é preciso um hex de verdade
     * (ícone do detalhe, faixa decorativa da linha, aba de filtro colorida).
     */
    protected function actionColor(): Attribute
    {
        return Attribute::make(
            get: fn () => match ($this->action) {
                'created', 'activated' => '#059669',
                'updated' => '#2563EB',
                'deactivated' => '#D97706',
                'deleted' => '#DC2626',
                default => '#64748B',
            },
        );
    }

    protected function subjectLabel(): Attribute
    {
        return Attribute::make(
            get: function (): string {
                if ($this->subject_type === null) {
                    return 'Sistema';
                }

                return self::SUBJECT_LABELS[$this->subject_type] ?? class_basename($this->subject_type);
            },
        );
    }

    /**
     * Nome de quem fez a ação: "Sistema" quando não havia usuário logado
     * (`user_id` nulo) e "Usuário removido" quando a conta foi excluída depois
     * (soft delete: a relação `user` vem vazia, mas o `user_id` continua lá).
     * Precisa do `user` carregado (with) nas listagens, para não gerar uma
     * consulta por linha.
     */
    protected function userName(): Attribute
    {
        return Attribute::make(
            get: fn (): string => $this->user_id === null
                ? 'Sistema'
                : ($this->user?->name ?? 'Usuário removido'),
        );
    }

    /**
     * As alterações guardadas no registro, prontas para a tela: rótulo em
     * pt-BR de cada campo e as datas já em dia/mês/ano. Cada item traz `old` e
     * `new` (campo que mudou de valor) ou só `value` (informação avulsa).
     *
     * @return array<string, array{old?: mixed, new?: mixed, value?: mixed}>
     */
    protected function formattedChanges(): Attribute
    {
        return Attribute::make(
            get: function (): array {
                $result = [];

                // getAttribute() e não $this->changes: "changes" também é o nome de uma
                // propriedade interna do Eloquent (os atributos alterados no último
                // save), que num model carregado do banco está sempre vazia.
                foreach ($this->getAttribute('changes') ?? [] as $field => $value) {
                    $field = (string) $field;
                    $label = self::FIELD_LABELS[$field] ?? ucfirst(str_replace('_', ' ', $field));

                    if (is_array($value) && array_key_exists('old', $value) && array_key_exists('new', $value)) {
                        $result[$label] = [
                            'old' => self::formatDateValue($field, $value['old']),
                            'new' => self::formatDateValue($field, $value['new']),
                        ];
                    } else {
                        $result[$label] = ['value' => self::formatDateValue($field, $value)];
                    }
                }

                return $result;
            },
        );
    }

    /**
     * Mostra em pt-BR (dia/mês/ano, com a hora quando o campo e o valor a têm)
     * o valor de um campo de data: "2026-11-10", "2026-11-10 09:00:00" ou o ISO
     * em UTC que o Carbon gravava antes de o ActivityLogger normalizar as datas.
     * Campo que não é de data, e valor que não parece uma data, passam direto.
     */
    private static function formatDateValue(string $field, mixed $value): mixed
    {
        if (! array_key_exists($field, self::DATE_FIELDS) || ! is_string($value) || preg_match('/^\d{4}-\d{2}-\d{2}([ T]\d{2}:\d{2}.*)?$/', $value) !== 1) {
            return $value;
        }

        try {
            $date = Carbon::parse($value)->setTimezone(config('app.timezone'))->locale('pt_BR');
        } catch (InvalidFormatException) {
            return $value;
        }

        $hasTime = self::DATE_FIELDS[$field] && preg_match('/^\d{4}-\d{2}-\d{2}$/', $value) !== 1;

        return $date->isoFormat($hasTime ? 'DD/MM/YYYY HH:mm' : 'DD/MM/YYYY');
    }
}
