<?php

namespace App\Services\WhatsApp;

use DomainException;
use Illuminate\Support\Facades\DB;

final class TemplateCatalog
{
    public function sync(WhatsAppCloudClient $client): int
    {
        $templates = $client->templates();
        $now = now();

        return DB::transaction(function () use ($templates, $now): int {
            $seen = [];

            foreach ($templates as $template) {
                $id = $template['id'] ?? null;
                $name = $template['name'] ?? null;
                $language = $template['language'] ?? null;
                $category = $template['category'] ?? null;
                $status = $template['status'] ?? null;

                if (! is_string($id) || ! ctype_digit($id) || strlen($id) > 100
                    || ! is_string($name) || ! preg_match('/^[a-z0-9_]{1,512}$/D', $name)
                    || ! is_string($language) || ! preg_match('/^[a-zA-Z_]{2,16}$/D', $language)
                    || ! is_string($category) || ! preg_match('/^[A-Z_]{1,32}$/D', $category)
                    || ! is_string($status) || ! preg_match('/^[A-Z_]{1,32}$/D', $status)) {
                    throw new DomainException('Meta returned unrecognized template metadata.');
                }

                $seen[] = $id;
                $key = ['name' => $name, 'language' => $language];
                $row = DB::table('whatsapp_templates')->where($key);
                $values = [
                    'meta_template_id' => $id,
                    'waba_id' => config()->string('whatsapp.waba_id'),
                    'category' => strtolower($category),
                    'status' => strtolower($status),
                    'parameter_schema' => json_encode(['body_text_count' => $this->bodyTextCount($template)], JSON_THROW_ON_ERROR),
                    'last_synced_at' => $now,
                    'updated_at' => $now,
                ];

                if ($row->exists()) {
                    $row->update($values);
                } else {
                    $row->insert($key + $values + ['created_at' => $now]);
                }
            }

            DB::table('whatsapp_templates')->whereNotNull('meta_template_id')->whereNotIn('meta_template_id', $seen)
                ->update(['status' => 'disabled', 'updated_at' => $now]);

            return count($templates);
        });
    }

    /** @param array<string, mixed> $template */
    private function bodyTextCount(array $template): ?int
    {
        $components = $template['components'] ?? null;
        if (! is_array($components) || ($template['parameter_format'] ?? 'POSITIONAL') !== 'POSITIONAL') {
            return null;
        }

        $count = null;
        foreach ($components as $component) {
            if (! is_array($component)) {
                return null;
            }

            $type = $component['type'] ?? null;
            $text = $component['text'] ?? null;
            if (! is_string($text) || ! in_array($type, ['BODY', 'FOOTER', 'HEADER'], true)
                || ($type === 'HEADER' && ($component['format'] ?? null) !== 'TEXT')) {
                return null;
            }

            if ($type !== 'BODY') {
                if (str_contains($text, '{{')) {
                    return null;
                }

                continue;
            }

            if ($count !== null) {
                return null;
            }

            preg_match_all('/\{\{([1-9][0-9]*)\}\}/', $text, $matches);
            $positions = array_unique(array_map('intval', $matches[1]));
            sort($positions);
            $count = count($positions);
            if ($count && ($positions !== range(1, $count))) {
                return null;
            }
            if (str_contains(preg_replace('/\{\{[1-9][0-9]*\}\}/', '', $text) ?? '', '{{')) {
                return null;
            }
        }

        return $count;
    }
}
