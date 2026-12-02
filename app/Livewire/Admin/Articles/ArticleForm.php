<?php

namespace App\Livewire\Admin\Articles;

use App\Models\Article;
use App\Models\Category;
use App\Services\ActivityLogger;
use App\Services\HtmlSanitizer;
use App\Services\StoredFiles;
use App\Services\UploadRules;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Livewire\WithFileUploads;

/**
 * Página admin de criação/edição de artigos do Mural (notícias/avisos
 * publicados aos usuários): conteúdo (o HTML do editor é limpo ao gravar),
 * categorias (um artigo pode ter várias), capa (cor/ícone ou imagem real),
 * campos personalizados e status de publicação; quem cria o artigo vira o
 * autor e a edição mantém o autor original. "Salvar" grava e volta pra
 * listagem; "Aplicar" grava sem sair da página, só pra conferir o resultado.
 * Ao gravar, os arquivos que o artigo deixou de usar (imagem em destaque,
 * anexos e imagens do corpo) saem do disco se nenhum outro registro os usa.
 */
class ArticleForm extends Component
{
    use WithFileUploads;

    /**
     * Formatos de imagem aceitos (destaque, corpo e campo "imagem"). O SVG
     * fica de fora de propósito: pode carregar script.
     */
    private const IMAGE_MIMES = 'jpg,jpeg,png,gif,webp';

    /**
     * Anexos aceitos no campo personalizado "arquivo": documentos, planilhas,
     * apresentações, texto, zip e imagens (conferidos por UploadRules::types,
     * que também aceita os .doc/.xls/.ppt antigos).
     *
     * @var list<string>
     */
    private const ATTACHMENT_EXTENSIONS = ['pdf', 'doc', 'docx', 'xls', 'xlsx', 'ppt', 'pptx', 'txt', 'zip', 'jpg', 'jpeg', 'png', 'gif', 'webp'];

    public ?Article $article = null;

    #[Validate('required|string|max:255')]
    public string $title = '';

    #[Validate('required|string|max:500')]
    public string $excerpt = '';

    #[Validate('required|string')]
    public string $body = '';

    /** @var array<int, int> */
    public array $categoryIds = [];

    public string $newCategoryId = '';

    #[Validate('required|regex:/^#[0-9a-fA-F]{6}$/')]
    public string $coverColor = '#064e3b';

    #[Validate('required|regex:/^[a-z0-9-]+$/')]
    public string $coverIcon = 'newspaper';

    public string $coverLabel = '';

    #[Validate('nullable|image|mimes:'.self::IMAGE_MIMES.'|max:4096')]
    public $featuredImage = null;

    public ?string $existingFeaturedImage = null;

    public int $authorId = 0;

    public string $scheduledDate = '';

    public string $scheduledTime = '';

    /** @var array<int, array{type: string, label: string, value: string, file: mixed, existingPath: ?string}> */
    public array $customFields = [];

    #[Validate('nullable|image|mimes:'.self::IMAGE_MIMES.'|max:4096')]
    public $bodyImage = null;

    public function mount(?Article $article = null): void
    {
        $this->authorId = auth()->id();
        $scheduledAt = now();

        if ($article) {
            $this->article = $article;
            $this->title = $article->title;
            $this->excerpt = $article->excerpt;
            $this->body = $article->body;
            $this->categoryIds = $article->categories->pluck('id')->all();
            $this->coverColor = $article->cover_color;
            $this->coverIcon = $article->cover_icon;
            $this->coverLabel = $article->cover_label ?? '';
            $this->existingFeaturedImage = $article->featured_image;
            $this->authorId = $article->author_id;
            $this->customFields = collect($article->custom_fields ?? [])
                ->map(fn (array $field) => [
                    'type' => $field['type'],
                    'label' => $field['label'],
                    'value' => $field['value'] ?? '',
                    'file' => null,
                    'existingPath' => in_array($field['type'], ['arquivo', 'imagem'], true) ? ($field['value'] ?? null) : null,
                ])
                ->all();
            // Rascunho sem data de publicação ainda: usa a data em que o
            // artigo foi criado (não "agora"), pra não quebrar a ordem de
            // criação quando o admin publicar sem escolher uma data nova.
            $scheduledAt = $article->published_at ?? $article->created_at;
        }

        $this->scheduledDate = $scheduledAt->format('Y-m-d');
        $this->scheduledTime = $scheduledAt->format('H:i');
    }

    /**
     * Combina data + hora escolhidas no card "Publicado" num único Carbon,
     * usado como `published_at` ao publicar/agendar ou reagendar o artigo.
     */
    private function scheduledAt(): Carbon
    {
        return Carbon::parse("{$this->scheduledDate} {$this->scheduledTime}");
    }

    public function addCategory(): void
    {
        $id = (int) $this->newCategoryId;

        if ($id && ! in_array($id, $this->categoryIds, true)) {
            $this->categoryIds[] = $id;
        }

        $this->newCategoryId = '';
    }

    public function removeCategory(int $categoryId): void
    {
        $this->categoryIds = array_values(array_diff($this->categoryIds, [$categoryId]));
    }

    public function removeFeaturedImage(): void
    {
        $this->existingFeaturedImage = null;
        $this->featuredImage = null;
    }

    /**
     * Quem grava precisa de "articles.create" (artigo novo) ou
     * "articles.update" (artigo existente). Vale para o salvar e também para
     * o envio da imagem do corpo, que grava no disco antes de qualquer "Salvar".
     */
    private function abortUnlessCanSave(): void
    {
        abort_unless(auth()->user()->can($this->article ? 'articles.update' : 'articles.create'), 403);
    }

    /**
     * Chamado automaticamente pelo Livewire quando o input de imagem do
     * corpo do artigo recebe um arquivo. Guarda no disco (em vez de mandar
     * a imagem em base64 pro editor, que inflava o payload do Livewire
     * acima do limite) e avisa o editor Tiptap via evento de navegador com
     * a URL já pronta pra inserir no texto.
     */
    public function updatedBodyImage(): void
    {
        $this->abortUnlessCanSave();

        $this->validate(['bodyImage' => 'required|image|mimes:'.self::IMAGE_MIMES.'|max:4096']);

        $path = $this->bodyImage->store('articles/body', 'public');
        $this->dispatch('tiptap-image-inserted', url: Storage::url($path));
        $this->bodyImage = null;
    }

    public function addCustomField(): void
    {
        $this->customFields[] = [
            'type' => 'texto',
            'label' => '',
            'value' => '',
            'file' => null,
            'existingPath' => null,
        ];
    }

    public function removeCustomField(int $index): void
    {
        unset($this->customFields[$index]);
        $this->customFields = array_values($this->customFields);
    }

    public function togglePublish(): void
    {
        abort_unless($this->article && auth()->user()->can('articles.update'), 403);

        if ($this->article->is_published) {
            $this->article->update(['is_published' => false]);
            ActivityLogger::deactivated($this->article);
            $this->dispatch('toast', title: 'Artigo', message: 'Artigo despublicado.', variant: 'warning');

            return;
        }

        $this->validate([
            'scheduledDate' => 'required|date',
            'scheduledTime' => 'required|date_format:H:i',
        ]);

        $publishedAt = $this->scheduledAt();

        $this->article->update([
            'is_published' => true,
            'published_at' => $publishedAt,
        ]);
        ActivityLogger::activated($this->article);

        $message = $publishedAt->isFuture() ? 'Artigo agendado com sucesso.' : 'Artigo publicado com sucesso.';
        $this->dispatch('toast', title: 'Artigo', message: $message, variant: 'success');
    }

    /**
     * Nomes em português dos campos nas mensagens de validação.
     *
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return [
            'categoryIds.*' => 'categoria',
            'coverColor' => 'cor da capa',
            'coverIcon' => 'ícone da capa',
            'featuredImage' => 'imagem em destaque',
            'bodyImage' => 'imagem',
            'authorId' => 'autor',
            'scheduledDate' => 'data',
            'scheduledTime' => 'hora',
            'customFields.*.type' => 'tipo',
            'customFields.*.label' => 'rótulo',
            'customFields.*.value' => 'endereço do link',
            'customFields.*.file' => 'arquivo',
        ];
    }

    /**
     * Regras dos campos personalizados que dependem do tipo escolhido: o link
     * só aceita endereço http(s) (nada de javascript: nem data:), a imagem só
     * os formatos de imagem e o anexo uma lista curta de tipos de arquivo.
     *
     * @return array<string, string|list<mixed>>
     */
    private function customFieldRules(): array
    {
        $rules = [];

        foreach ($this->customFields as $index => $field) {
            $type = $field['type'] ?? null;

            if ($type === 'link') {
                $rules["customFields.{$index}.value"] = 'required|url:http,https|max:2048';
            }

            $rules["customFields.{$index}.file"] = $type === 'imagem'
                ? 'nullable|image|mimes:'.self::IMAGE_MIMES.'|max:10240'
                : ['nullable', 'file', ...UploadRules::types(self::ATTACHMENT_EXTENSIONS), 'max:10240'];
        }

        return $rules;
    }

    /**
     * Caminhos dos arquivos guardados nos campos personalizados do tipo
     * "arquivo" ou "imagem", como estão no JSON salvo no banco.
     *
     * @param  array<int, array<string, mixed>>|null  $customFields
     * @return list<string>
     */
    private function attachmentPaths(?array $customFields): array
    {
        return collect($customFields ?? [])
            ->whereIn('type', ['arquivo', 'imagem'])
            ->pluck('value')
            ->filter()
            ->values()
            ->all();
    }

    /**
     * Monta os dados validados, salva o artigo (criando ou atualizando) e
     * sincroniza os campos personalizados. Usado por save() e apply().
     *
     * Os arquivos que o artigo deixou de usar só saem do disco depois de
     * gravar, e sempre a partir do que estava salvo no banco — nunca de
     * `existingFeaturedImage`/`existingPath`, que o navegador pode alterar.
     */
    protected function persistArticle(): Article
    {
        $this->abortUnlessCanSave();

        $this->validate([
            'title' => 'required|string|max:255',
            'excerpt' => 'required|string|max:500',
            'body' => 'required|string',
            'categoryIds.*' => Rule::exists('categories', 'id')->where('type', 'article'),
            'coverColor' => 'required|regex:/^#[0-9a-fA-F]{6}$/',
            'coverIcon' => 'required|regex:/^[a-z0-9-]+$/',
            'featuredImage' => 'nullable|image|mimes:'.self::IMAGE_MIMES.'|max:4096',
            'authorId' => 'required|exists:users,id',
            'scheduledDate' => 'required|date',
            'scheduledTime' => 'required|date_format:H:i',
            'customFields.*.type' => 'required|in:texto,link,arquivo,imagem',
            'customFields.*.label' => 'required|string|max:255',
            ...$this->customFieldRules(),
        ]);

        $previousFeaturedImage = $this->article?->featured_image;
        $previousBody = $this->article?->body;
        $previousAttachments = $this->attachmentPaths($this->article?->custom_fields);

        $data = [
            'title' => $this->title,
            'excerpt' => $this->excerpt,
            'body' => HtmlSanitizer::clean($this->body),
            'cover_color' => $this->coverColor,
            'cover_icon' => $this->coverIcon,
            'cover_label' => $this->coverLabel !== '' ? $this->coverLabel : null,
            'author_id' => $this->authorId,
            'custom_fields' => $this->resolveCustomFields(),
        ];

        if ($this->article?->is_published) {
            $data['published_at'] = $this->scheduledAt();
        }

        if ($this->featuredImage) {
            $data['featured_image'] = $this->featuredImage->store('articles', 'public');
        } elseif ($this->existingFeaturedImage === null) {
            $data['featured_image'] = null;
        }

        if ($this->article) {
            $changes = ActivityLogger::diff($this->article, $data);
            $this->article->update($data);
            if ($changes !== []) {
                ActivityLogger::updated($this->article, $changes);
            }
            $article = $this->article;
        } else {
            // Artigo novo entra publicado (ou agendado, se a data/hora
            // escolhida for futura) — não faz sentido forçar rascunho e
            // exigir um passo extra de publicar depois.
            $article = Article::create($data + [
                'is_published' => true,
                'published_at' => $this->scheduledAt(),
            ]);
            ActivityLogger::created($article);
            $this->article = $article;
        }

        $article->categories()->sync($this->categoryIds);

        StoredFiles::replace($previousFeaturedImage, $article->featured_image);
        StoredFiles::replaceInHtml($previousBody, $article->body);
        foreach (array_diff($previousAttachments, $this->attachmentPaths($article->custom_fields)) as $path) {
            StoredFiles::deleteIfUnreferenced($path);
        }

        return $article;
    }

    /**
     * Para "arquivo"/"imagem", envia o upload (se houver um novo) e guarda
     * só o caminho no JSON — o objeto de upload em si não é persistível. O
     * anexo "arquivo" grava por UploadRules::store, que mantém a extensão dos
     * .doc/.xls/.ppt antigos (o ->store() do Laravel os gravaria sem extensão).
     */
    private function resolveCustomFields(): array
    {
        return array_map(function (array $field) {
            $value = $field['value'] ?? '';

            if (in_array($field['type'], ['arquivo', 'imagem'], true)) {
                $value = $field['existingPath'] ?? '';

                if ($field['file']) {
                    $value = $field['type'] === 'arquivo'
                        ? UploadRules::store($field['file'], 'articles/custom')
                        : $field['file']->store('articles/custom', 'public');
                }
            }

            return [
                'type' => $field['type'],
                'label' => $field['label'],
                'value' => $value,
            ];
        }, $this->customFields);
    }

    public function apply(): void
    {
        $article = $this->persistArticle();

        $this->existingFeaturedImage = $article->featured_image;
        $this->featuredImage = null;

        foreach ($this->customFields as $index => $field) {
            if (in_array($field['type'], ['arquivo', 'imagem'], true)) {
                $this->customFields[$index]['existingPath'] = $article->custom_fields[$index]['value'] ?? null;
                $this->customFields[$index]['file'] = null;
            }
        }

        $this->dispatch('toast', title: 'Artigo', message: 'Alterações aplicadas. Confira abaixo se está correto.', variant: 'success');
    }

    public function save(): void
    {
        $this->persistArticle();

        session()->flash('toast', ['title' => 'Artigo', 'message' => 'Artigo salvo com sucesso.', 'variant' => 'success']);
        $this->redirect(route('admin.articles.index'), navigate: true);
    }

    public function render()
    {
        $categories = Category::orderBy('name')->get();

        return view('livewire.admin.articles.article-form', [
            'selectedCategories' => $categories->whereIn('id', $this->categoryIds),
            'availableCategories' => $categories->whereNotIn('id', $this->categoryIds),
        ])->layout('layouts.admin', ['title' => $this->article ? 'Editar Artigo' : 'Novo Artigo']);
    }
}
