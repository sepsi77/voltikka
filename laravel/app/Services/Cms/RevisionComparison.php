<?php

namespace App\Services\Cms;

use App\Models\Cms\CmsRevision;

/** What changed between two documents: whole fields, and blocks matched by their id. */
final class RevisionComparison
{
    /** @return array{fields: list<array<string, mixed>>, blocks: array<string, list<array<string, mixed>>>} */
    public function compare(CmsRevision $from, CmsRevision $to): array
    {
        $before = $from->document;
        $after = $to->document;
        $blocks = $this->blocks($before['blocks'], $after['blocks']);
        unset($before['blocks'], $after['blocks']);

        return ['fields' => $this->fields($before, $after), 'blocks' => $blocks];
    }

    /**
     * @param  array<string, mixed>  $before
     * @param  array<string, mixed>  $after
     * @return list<array{field: string, before: mixed, after: mixed}>
     */
    private function fields(array $before, array $after): array
    {
        $changes = [];
        foreach (array_keys($before + $after) as $field) {
            $old = $before[$field] ?? null;
            $new = $after[$field] ?? null;
            if ($old !== $new) {
                $changes[] = ['field' => $field, 'before' => $old, 'after' => $new];
            }
        }

        return $changes;
    }

    /**
     * @param  list<array<string, mixed>>  $before
     * @param  list<array<string, mixed>>  $after
     * @return array{added: list<array<string, mixed>>, removed: list<array<string, mixed>>, moved: list<array<string, mixed>>, changed: list<array<string, mixed>>}
     */
    private function blocks(array $before, array $after): array
    {
        $old = array_column($before, null, 'id');
        $new = array_column($after, null, 'id');
        $oldIndex = array_flip(array_column($before, 'id'));
        $newIndex = array_flip(array_column($after, 'id'));
        $common = array_intersect_key($newIndex, $oldIndex);
        $kept = $this->longestOrderedRun(array_map(fn (string $id) => $oldIndex[$id], array_keys($common)));

        $result = ['added' => [], 'removed' => [], 'moved' => [], 'changed' => []];
        foreach (array_diff_key($newIndex, $oldIndex) as $id => $index) {
            $result['added'][] = ['id' => (string) $id, 'index' => $index, 'block' => $new[$id]];
        }
        foreach (array_diff_key($oldIndex, $newIndex) as $id => $index) {
            $result['removed'][] = ['id' => (string) $id, 'index' => $index, 'block' => $old[$id]];
        }
        foreach ($common as $id => $index) {
            if (! isset($kept[$oldIndex[$id]])) {
                $result['moved'][] = ['id' => (string) $id, 'from' => $oldIndex[$id], 'to' => $index];
            }
            if (($fields = $this->fields($old[$id], $new[$id])) !== []) {
                $result['changed'][] = ['id' => (string) $id, 'type' => $new[$id]['type'], 'fields' => $fields];
            }
        }

        return $result;
    }

    /**
     * The longest increasing subsequence of old positions, read in the new order. These blocks kept
     * their order, so only the others count as moved: a new first block does not "move" all the rest.
     *
     * @param  list<int>  $positions
     * @return array<int, true> the kept old positions as keys
     */
    private function longestOrderedRun(array $positions): array
    {
        $length = $previous = [];
        $best = null;
        foreach ($positions as $i => $position) {
            [$length[$i], $previous[$i]] = [1, null];
            for ($j = 0; $j < $i; $j++) {
                if ($positions[$j] < $position && $length[$j] >= $length[$i]) {
                    [$length[$i], $previous[$i]] = [$length[$j] + 1, $j];
                }
            }
            if ($best === null || $length[$i] > $length[$best]) {
                $best = $i;
            }
        }

        $kept = [];
        for ($i = $best; $i !== null; $i = $previous[$i]) {
            $kept[$positions[$i]] = true;
        }

        return $kept;
    }
}
