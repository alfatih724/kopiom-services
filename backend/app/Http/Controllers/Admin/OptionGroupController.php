<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Http\Resources\OptionGroupResource;
use App\Models\OptionGroup;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class OptionGroupController extends Controller
{
    public function store(Request $request): JsonResponse
    {
        $group = new OptionGroup(['sort' => (int) OptionGroup::max('sort') + 1]);

        return (new OptionGroupResource($this->save($request, $group)))->response()->setStatusCode(201);
    }

    public function update(Request $request, OptionGroup $group): OptionGroupResource
    {
        return new OptionGroupResource($this->save($request, $group));
    }

    /** Aman untuk pesanan lama: nama dan harga pilihannya sudah disalin ke pesanan. */
    public function destroy(OptionGroup $group): Response
    {
        $group->delete();

        return response()->noContent();
    }

    private function save(Request $request, OptionGroup $group): OptionGroup
    {
        $data = $request->validate([
            'name' => ['required', 'string', 'max:40'],
            'note' => ['nullable', 'string', 'max:60'],
            'is_required' => ['required', 'boolean'],
            'is_active' => ['required', 'boolean'],
            'max_select' => ['required', 'integer', 'between:1,10'],
            'options' => ['required', 'array', 'min:1', 'max:20'],
            'options.*.id' => ['nullable', 'integer'],
            'options.*.name' => ['required', 'string', 'max:40', 'distinct:ignore_case'],
            'options.*.price' => ['required', 'integer', 'between:0,1000000'],
            'options.*.is_default' => ['required', 'boolean'],
            'options.*.is_active' => ['required', 'boolean'],
        ]);
        if (count(array_filter($data['options'], fn ($o) => $o['is_default'])) > $data['max_select']) {
            throw ValidationException::withMessages(['options' => 'Pilihan bawaan lebih banyak dari jumlah maksimal.']);
        }

        return DB::transaction(function () use ($group, $data) {
            $group->fill(collect($data)->except('options')->all())->save();
            $kept = [];
            foreach ($data['options'] as $position => $row) {
                $option = $group->options()->findOrNew($row['id'] ?? null);
                $option->fill([...collect($row)->except('id')->all(), 'sort' => $position]);
                $group->options()->save($option);
                $kept[] = $option->id;
            }
            $group->options()->whereNotIn('id', $kept)->delete();

            return $group->load('options');
        });
    }
}
