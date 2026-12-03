<?php

namespace App\Models;

use Database\Factories\VideoFactory;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\MorphToMany;
use Illuminate\Support\Facades\Storage;

/**
 * Vídeo institucional divulgado aos usuários, cuja URL original (YouTube
 * ou Vimeo) é convertida para um link de embed via embedUrl(); URLs de
 * outras origens não são embutidas (embedUrl() devolve vazio e a tela mostra o link).
 */
class Video extends Model
{
    /** @use HasFactory<VideoFactory> */
    use HasFactory;

    protected $fillable = ['title', 'description', 'url', 'thumbnail_path', 'is_published'];

    protected function casts(): array
    {
        return [
            'is_published' => 'boolean',
        ];
    }

    /**
     * Converte a URL "normal" do YouTube/Vimeo salva no registro para o
     * formato de embed exigido pelo player em <iframe>. Só estes hosts são
     * embutíveis: youtube.com, youtu.be, youtube-nocookie.com, vimeo.com e
     * player.vimeo.com (com ou sem "www."/"m."). Qualquer outra URL (outro
     * host, `javascript:`, `data:`, caminho relativo...) devolve vazio — o
     * resultado vai direto para o `src` do <iframe>, e embutir uma página
     * qualquer de terceiros (ou executar um esquema perigoso) não é aceitável.
     * Quem exibe o vídeo mostra, nesse caso, um link para a URL original.
     */
    public function embedUrl(): string
    {
        $parts = parse_url(trim((string) $this->url));

        if (! is_array($parts) || ! in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true) || empty($parts['host'])) {
            return '';
        }

        $host = preg_replace('/^(?:www|m)\./', '', strtolower($parts['host']));
        $path = $parts['path'] ?? '';
        parse_str($parts['query'] ?? '', $query);

        if (in_array($host, ['youtube.com', 'youtube-nocookie.com'], true)) {
            $id = $path === '/watch' && is_string($query['v'] ?? null)
                ? $query['v']
                : (preg_match('~^/(?:embed|shorts|live|v)/([^/?#]+)~', $path, $matches) === 1 ? $matches[1] : null);
        } elseif ($host === 'youtu.be') {
            $id = ltrim($path, '/');
        } else {
            return $this->vimeoEmbedUrl($host, $path, $query);
        }

        return is_string($id) && preg_match('/^[A-Za-z0-9_-]+$/', $id) === 1
            ? 'https://www.youtube.com/embed/'.$id
            : '';
    }

    /**
     * A URL original do vídeo, só se for http/https (senão vazia): é o que as
     * telas usam como link "abrir o vídeo" quando o host não é embutível
     * (ver embedUrl()), sem nunca expor um esquema como `javascript:`.
     */
    public function externalUrl(): string
    {
        $url = trim((string) $this->url);

        return preg_match('~^https?://~i', $url) === 1 ? $url : '';
    }

    /**
     * Embed do Vimeo (vimeo.com/ID, vimeo.com/ID/HASH para vídeos não
     * listados, player.vimeo.com/video/ID?h=HASH); vazio se o host ou o
     * formato não bater.
     *
     * @param  array<string, mixed>  $query
     */
    private function vimeoEmbedUrl(string $host, string $path, array $query): string
    {
        if ($host === 'vimeo.com' && preg_match('~^/(\d+)(?:/([A-Fa-f0-9]+))?/?$~', $path, $matches) === 1) {
            $id = $matches[1];
            $hash = $matches[2] ?? null;
        } elseif ($host === 'player.vimeo.com' && preg_match('~^/video/(\d+)/?$~', $path, $matches) === 1) {
            $id = $matches[1];
            $hash = is_string($query['h'] ?? null) && preg_match('/^[A-Fa-f0-9]+$/', $query['h']) === 1 ? $query['h'] : null;
        } else {
            return '';
        }

        return 'https://player.vimeo.com/video/'.$id.($hash ? '?h='.$hash : '');
    }

    /**
     * Capa pra exibir nos cards de listagem: usa o arquivo enviado em
     * `thumbnail_path`, se houver; senão tenta a miniatura automática do
     * YouTube (gratuita, previsível pela URL) — vídeos de outras origens
     * sem thumbnail enviado ficam sem capa (o card mostra um ícone no lugar).
     */
    public function thumbnailUrl(): ?string
    {
        if ($this->thumbnail_path) {
            return Storage::url($this->thumbnail_path);
        }

        if (preg_match('/(?:youtu\.be\/|youtube\.com\/watch\?v=)([A-Za-z0-9_-]+)/', $this->url, $matches)) {
            return "https://img.youtube.com/vi/{$matches[1]}/hqdefault.jpg";
        }

        return null;
    }

    /**
     * Identifica a plataforma de origem a partir da URL, pra exibir um
     * selo (YouTube/Vimeo/link externo) na listagem do admin.
     */
    public function platform(): string
    {
        if (preg_match('/youtu\.be\/|youtube\.com/', $this->url)) {
            return 'youtube';
        }

        if (preg_match('/vimeo\.com/', $this->url)) {
            return 'vimeo';
        }

        return 'other';
    }

    public function likedByUsers(): MorphToMany
    {
        return $this->morphToMany(User::class, 'likeable', 'likes')->withTimestamps();
    }

    public function isLikedBy(User $user): bool
    {
        return $this->likedByUsers()->where('user_id', $user->id)->exists();
    }

    public function incrementViews(): void
    {
        $this->increment('views_count');
    }
}
