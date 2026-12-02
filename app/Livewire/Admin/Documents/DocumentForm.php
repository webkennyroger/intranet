<?php

namespace App\Livewire\Admin\Documents;

use App\Models\Document;
use App\Models\DocumentCategory;
use App\Models\Media;
use App\Services\ActivityLogger;
use App\Services\StoredFiles;
use App\Services\UploadRules;
use Closure;
use Illuminate\Contracts\View\View;
use Illuminate\Support\Collection;
use Illuminate\Support\Facades\Storage;
use Illuminate\Validation\Rule;
use Livewire\Attributes\Validate;
use Livewire\Component;
use Livewire\Features\SupportFileUploads\TemporaryUploadedFile;
use Livewire\WithFileUploads;

/**
 * Formulário admin de criação/edição de documentos: título, descrição
 * (texto livre), link (abre uma página — independente da descrição),
 * pasta/categoria e arquivo — que pode ser um upload novo (um único campo
 * de arrastar-e-soltar que aceita um ou vários arquivos de uma vez, igual
 * ao de Fotos) ou um arquivo já existente na Biblioteca de Mídia (evita
 * duplicar upload). O upload só aceita tipos de documento (ver
 * ALLOWED_EXTENSIONS) e trocar o arquivo apaga o antigo do disco, se
 * ninguém mais o usa. Soltar vários arquivos de uma vez, só na criação, cria
 * um Documento por arquivo (título = nome do arquivo), ignorando os campos
 * de título/descrição/link do formulário. Documento novo entra sempre
 * publicado — despublicar é uma ação separada na tabela, não um campo
 * deste formulário.
 */
class DocumentForm extends Component
{
    use WithFileUploads;

    /**
     * Extensões aceitas no upload: documentos de escritório, planilhas,
     * apresentações, texto, compactados e imagens comuns. O UploadRules
     * confere tanto o nome dado pelo usuário quanto o conteúdo real do
     * arquivo, tolerando Word/Excel/PowerPoint antigos que o libmagic informa
     * como application/CDFV2.
     *
     * @var list<string>
     */
    public const ALLOWED_EXTENSIONS = [
        'pdf', 'doc', 'docx', 'odt', 'xls', 'xlsx', 'ods', 'csv', 'ppt', 'pptx', 'odp',
        'txt', 'zip', 'rar', 'jpg', 'jpeg', 'png', 'webp',
    ];

    /**
     * Tamanho máximo de cada arquivo, em KB (10 MB), bem abaixo do teto de
     * 64 MB que o Livewire aceita no upload temporário.
     */
    public const MAX_FILE_SIZE_KB = 10240;

    public ?Document $document = null;

    #[Validate('required|string|max:255')]
    public string $title = '';

    #[Validate('nullable|string|max:1000')]
    public string $description = '';

    #[Validate('nullable|url|max:2048')]
    public string $link = '';

    public string $documentCategoryId = '';

    /** @var array<int, TemporaryUploadedFile> */
    public array $files = [];

    public bool $useExistingFile = false;

    public string $existingFileSearch = '';

    public ?string $existingFilePath = null;

    public ?string $existingFileLabel = null;

    public function mount(?Document $document = null): void
    {
        if ($document) {
            $this->document = $document;
            $this->title = $document->title;
            $this->description = (string) $document->description;
            $this->link = (string) $document->link;
            $this->documentCategoryId = (string) $document->document_category_id;
        }
    }

    public function pickExistingFile(string $path, string $label): void
    {
        $this->existingFilePath = $path;
        $this->existingFileLabel = $label;

        if ($this->title === '') {
            $this->title = $label;
        }
    }

    public function clearExistingFile(): void
    {
        $this->existingFilePath = null;
        $this->existingFileLabel = null;
    }

    public function removeFile(int $index): void
    {
        unset($this->files[$index]);
        $this->files = array_values($this->files);
    }

    public function save(): void
    {
        if (! $this->document && count($this->files) > 1) {
            $this->saveBulk();

            return;
        }

        abort_unless(auth()->user()->can($this->document ? 'documents.update' : 'documents.create'), 403);

        $this->validate([
            'title' => 'required|string|max:255',
            'description' => 'nullable|string|max:1000',
            'link' => 'nullable|url:http,https|max:2048',
            'files.*' => $this->fileRules(),
            'documentCategoryId' => $this->categoryRules(),
        ]);

        if ($this->useExistingFile && $this->existingFilePath !== null && ! $this->existingFiles()->contains('path', $this->existingFilePath)) {
            $this->addError('files', 'O arquivo escolhido não está mais disponível na Biblioteca de Mídia. Escolha outro.');

            return;
        }

        $file = $this->files[0] ?? null;
        $hasFileOrLink = ($this->useExistingFile ? $this->existingFilePath : $file) || $this->document?->file_path || $this->link !== '';

        if (! $hasFileOrLink) {
            $this->addError('files', 'Envie um arquivo, escolha um já existente na Biblioteca de Mídia, ou informe um link.');

            return;
        }

        $data = [
            'title' => $this->title,
            'description' => $this->description !== '' ? $this->description : null,
            'link' => $this->link !== '' ? $this->link : null,
            'document_category_id' => $this->documentCategoryId !== '' ? $this->documentCategoryId : null,
        ];

        if ($this->useExistingFile && $this->existingFilePath) {
            $data['file_path'] = $this->existingFilePath;
        } elseif (! $this->useExistingFile && $file) {
            $data['file_path'] = $this->storeFile($file);
        }

        if ($this->document) {
            $oldFilePath = $this->document->file_path;
            $changes = ActivityLogger::diff($this->document, $data);
            $this->document->update($data);
            if ($changes !== []) {
                ActivityLogger::updated($this->document, $changes);
            }
            StoredFiles::replace($oldFilePath, $this->document->file_path);
            $this->dispatch('toast', title: 'Documento', message: 'Documento atualizado com sucesso.', variant: 'success');
        } else {
            $document = Document::create([...$data, 'is_published' => true]);
            ActivityLogger::created($document);
            $this->dispatch('toast', title: 'Documento', message: 'Documento criado com sucesso.', variant: 'success');
        }

        $this->dispatch('document-saved');
        $this->reset(['title', 'description', 'link', 'files', 'documentCategoryId', 'useExistingFile', 'existingFilePath', 'existingFileLabel', 'existingFileSearch']);
    }

    /**
     * Mais de um arquivo soltos de uma vez no mesmo campo: um Documento por
     * arquivo, título = nome do arquivo. Título/descrição/link do
     * formulário não se aplicam aqui (cada arquivo é um documento distinto).
     */
    private function saveBulk(): void
    {
        abort_unless(auth()->user()->can('documents.create'), 403);

        $this->validate([
            'files.*' => $this->fileRules(),
            'documentCategoryId' => $this->categoryRules(),
        ]);

        $categoryId = $this->documentCategoryId !== '' ? $this->documentCategoryId : null;
        $count = 0;

        foreach ($this->files as $uploadedFile) {
            $path = $this->storeFile($uploadedFile);

            $document = Document::create([
                'title' => pathinfo($uploadedFile->getClientOriginalName(), PATHINFO_FILENAME),
                'description' => null,
                'document_category_id' => $categoryId,
                'file_path' => $path,
                'is_published' => true,
            ]);
            ActivityLogger::created($document);
            $count++;
        }

        $this->dispatch('toast', title: 'Documentos', message: "{$count} documento(s) criado(s) com sucesso.", variant: 'success');
        $this->dispatch('document-saved');
        $this->reset(['files', 'documentCategoryId']);
    }

    /**
     * Regras de cada arquivo novo enviado (um ou vários): só os tipos de
     * ALLOWED_EXTENSIONS, pelo nome e pelo conteúdo real, e até MAX_FILE_SIZE_KB.
     *
     * @return list<string|Closure>
     */
    private function fileRules(): array
    {
        return ['file', ...UploadRules::types(self::ALLOWED_EXTENSIONS), 'max:'.self::MAX_FILE_SIZE_KB];
    }

    /**
     * Grava o arquivo em documents/ com nome aleatório e a extensão certa (a
     * do conteúdo real ou, no Office antigo detectado como OLE2, a enviada).
     */
    private function storeFile(TemporaryUploadedFile $file): string
    {
        return UploadRules::store($file, 'documents');
    }

    /**
     * A pasta, quando informada, precisa ser uma pasta de Documentos que
     * ainda existe (outra pessoa pode tê-la excluído com o formulário aberto)
     * e não uma categoria de outro módulo, que divide a mesma tabela.
     *
     * @return list<mixed>
     */
    private function categoryRules(): array
    {
        return ['nullable', Rule::exists(DocumentCategory::class, 'id')->where('type', 'document')];
    }

    /**
     * Nomes dos campos nas mensagens de erro de validação.
     *
     * @return array<string, string>
     */
    protected function validationAttributes(): array
    {
        return ['files.*' => 'arquivo', 'documentCategoryId' => 'pasta'];
    }

    /**
     * Arquivos já existentes (documentos cadastrados + uploads diretos da
     * Biblioteca de Mídia que não sejam imagem), pra reaproveitar sem
     * precisar enviar de novo. Não entra arquivo de capa de artigo, foto de
     * álbum ou foto do Conselho — só o que já é, de fato, um "documento".
     * O save() confere o caminho escolhido contra esta lista, já que
     * existingFilePath é uma propriedade pública que o navegador pode alterar.
     *
     * @return Collection<int, array{path: string, name: string, source: string}>
     */
    private function existingFiles(): Collection
    {
        $options = collect();

        Document::whereNotNull('file_path')
            ->when($this->document, fn ($q) => $q->where('id', '!=', $this->document->id))
            ->get()
            ->each(function (Document $d) use ($options) {
                $options->push(['path' => $d->file_path, 'name' => $d->title, 'source' => 'Documentos']);
            });

        Media::all()->each(function (Media $m) use ($options) {
            $extension = strtolower(pathinfo($m->path, PATHINFO_EXTENSION));
            if (! in_array($extension, ['jpg', 'jpeg', 'png', 'gif', 'webp', 'svg'], true)) {
                $options->push(['path' => $m->path, 'name' => $m->name, 'source' => $m->source ?? 'Outros']);
            }
        });

        return $options->filter(fn (array $o) => Storage::disk('public')->exists($o['path']))->values();
    }

    /**
     * Os arquivos de existingFiles() que batem com a busca digitada no seletor.
     *
     * @return Collection<int, array{path: string, name: string, source: string}>
     */
    private function existingFileOptions(): Collection
    {
        $options = $this->existingFiles();

        if ($this->existingFileSearch !== '') {
            $options = $options->filter(fn (array $o) => str_contains(strtolower($o['name']), strtolower($this->existingFileSearch)));
        }

        return $options->values();
    }

    public function render(): View
    {
        return view('livewire.admin.documents.document-form', [
            'categories' => DocumentCategory::orderBy('name')->get(),
            'existingFileOptions' => $this->useExistingFile && ! $this->existingFileLabel ? $this->existingFileOptions() : collect(),
            'allowedExtensions' => self::ALLOWED_EXTENSIONS,
            'maxFileSizeMb' => intdiv(self::MAX_FILE_SIZE_KB, 1024),
        ]);
    }
}
