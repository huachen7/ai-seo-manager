<?php

declare(strict_types=1);

namespace App\Domain\WordPress;

use App\Models\SiteIntegration;
use App\Support\ApiException;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Http\Client\Response;
use Illuminate\Support\Facades\Http;

/**
 * 最小化的 WordPress REST API 客户端。
 * 只使用应用密码（Application Password）Basic Auth，不保存也不回传明文。
 */
final class WordPressClient
{
    public function __construct(private readonly SiteIntegration $integration) {}

    public function test(): array
    {
        $response = $this->get('users/me', ['context' => 'edit']);
        $this->assertOk($response, '连接 WordPress 失败');

        return [
            'ok' => true,
            'user' => (string) ($response->json('name') ?? ''),
            'roles' => $response->json('roles') ?? [],
        ];
    }

    /** @return array<string, mixed>|null */
    public function findPostByUrl(string $url): ?array
    {
        $path = (string) (parse_url($url, PHP_URL_PATH) ?: '');
        $slug = trim(basename(rtrim($path, '/')), '/');
        if ($slug === '') {
            return null;
        }
        $response = $this->get('posts', [
            'slug' => $slug,
            'status' => 'publish,draft,pending,private,future',
            'context' => 'edit',
            'per_page' => 1,
        ]);
        $this->assertOk($response, '查询 WordPress 文章失败');
        $rows = $response->json();
        if (! is_array($rows) || $rows === []) {
            return null;
        }

        return is_array($rows[0] ?? null) ? $rows[0] : null;
    }

    /** @return array<string, mixed> */
    public function getPost(int $id): array
    {
        $response = $this->get('posts/'.$id, ['context' => 'edit']);
        $this->assertOk($response, '读取 WordPress 文章失败');

        return (array) $response->json();
    }

    /** @return array<string, mixed> */
    public function updatePost(int $id, array $data): array
    {
        $response = $this->post('posts/'.$id, $data);
        $this->assertOk($response, '更新 WordPress 文章失败');

        return (array) $response->json();
    }

    /** @return array<string, mixed> */
    public function createPost(array $data): array
    {
        $response = $this->post('posts', $data);
        $this->assertOk($response, '创建 WordPress 文章失败');

        return (array) $response->json();
    }

    private function get(string $path, array $query = []): Response
    {
        try {
            return $this->request()->get($this->endpoint($path), $query);
        } catch (ConnectionException $e) {
            throw new ApiException('wordpress_unreachable', '无法连接 WordPress：'.$e->getMessage(), 422);
        }
    }

    private function post(string $path, array $data): Response
    {
        try {
            return $this->request()->post($this->endpoint($path), $data);
        } catch (ConnectionException $e) {
            throw new ApiException('wordpress_unreachable', '无法连接 WordPress：'.$e->getMessage(), 422);
        }
    }

    private function request(): PendingRequest
    {
        return Http::withBasicAuth(
            (string) $this->integration->username,
            (string) $this->integration->app_password,
        )
            ->acceptJson()
            ->asJson()
            ->timeout(20);
    }

    private function endpoint(string $path): string
    {
        return rtrim((string) $this->integration->base_url, '/').'/wp-json/wp/v2/'.ltrim($path, '/');
    }

    private function assertOk(Response $response, string $fallback): void
    {
        if ($response->successful()) {
            return;
        }
        $message = $response->json('message');
        $detail = is_string($message) && $message !== '' ? $message : $fallback.'（HTTP '.$response->status().'）';
        throw new ApiException('wordpress_api_error', $detail, 422, ['status' => $response->status()]);
    }
}
