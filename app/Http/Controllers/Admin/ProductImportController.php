<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\Category;
use App\Models\Product;
use App\Services\ProductSkuGenerator;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;
use Illuminate\View\View;
use Symfony\Component\HttpFoundation\StreamedResponse;

class ProductImportController extends Controller
{
    public function __construct(private ProductSkuGenerator $skuGenerator) {}

    public function create(): View
    {
        return view('admin.products.import', [
            'categories' => Category::orderBy('name_ar')->get(['id', 'name_ar', 'name_en', 'slug']),
            'columns' => $this->columns(),
            'sampleRows' => $this->sampleRows(),
        ]);
    }

    public function template(): StreamedResponse
    {
        $columns = array_column($this->columns(), 'key');
        $sample = $this->sampleRows()[0] ?? [];

        $headers = [
            'Content-Type' => 'text/csv; charset=UTF-8',
            'Content-Disposition' => 'attachment; filename="maqam-products-template.csv"',
        ];

        return response()->stream(function () use ($columns, $sample) {
            $out = fopen('php://output', 'w');
            fwrite($out, "\xEF\xBB\xBF");
            fputcsv($out, $columns);
            fputcsv($out, array_map(fn ($key) => $sample[$key] ?? '', $columns));
            fclose($out);
        }, 200, $headers);
    }

    /**
     * @return list<array{key: string, required: bool, note: string}>
     */
    private function columns(): array
    {
        return [
            ['key' => 'sku', 'required' => false, 'note' => 'col_sku'],
            ['key' => 'name_en', 'required' => true, 'note' => 'col_name'],
            ['key' => 'name_ar', 'required' => true, 'note' => 'col_name'],
            ['key' => 'category_id', 'required' => false, 'note' => 'col_category_id'],
            ['key' => 'category_slug', 'required' => false, 'note' => 'col_category_slug'],
            ['key' => 'price', 'required' => true, 'note' => 'col_price'],
            ['key' => 'stock_quantity', 'required' => false, 'note' => 'col_stock'],
            ['key' => 'description_en', 'required' => false, 'note' => 'col_desc'],
            ['key' => 'description_ar', 'required' => false, 'note' => 'col_desc'],
            ['key' => 'production_code', 'required' => false, 'note' => 'col_production'],
            ['key' => 'is_active', 'required' => false, 'note' => 'col_active'],
        ];
    }

    /**
     * @return list<array<string, string>>
     */
    private function sampleRows(): array
    {
        return [
            [
                'sku' => '',
                'name_en' => 'Wall Socket',
                'name_ar' => 'فيش حائط',
                'category_id' => '',
                'category_slug' => 'sockets',
                'price' => '45',
                'stock_quantity' => '100',
                'description_en' => 'Premium wall socket',
                'description_ar' => 'فيش حائط فاخر',
                'production_code' => '',
                'is_active' => '1',
            ],
            [
                'sku' => 'MQ-SW-001',
                'name_en' => 'Light Switch',
                'name_ar' => 'مفتاح إضاءة',
                'category_id' => '',
                'category_slug' => 'switches',
                'price' => '35',
                'stock_quantity' => '50',
                'description_en' => 'Single gang switch',
                'description_ar' => 'مفتاح مفرد',
                'production_code' => 'PR-100',
                'is_active' => '1',
            ],
        ];
    }

    public function store(Request $request): RedirectResponse
    {
        $request->validate([
            'file' => ['required', 'file', 'mimes:csv,txt', 'max:5120'],
        ]);

        $handle = fopen($request->file('file')->getRealPath(), 'r');
        if ($handle === false) {
            return back()->withErrors(['file' => __('admin.import.read_failed')]);
        }

        $header = fgetcsv($handle);
        if (! $header) {
            fclose($handle);

            return back()->withErrors(['file' => __('admin.import.empty')]);
        }

        $header = array_map(fn ($h) => strtolower(trim((string) $h, "\xEF\xBB\xBF \t\n\r\0\x0B")), $header);
        $required = ['name_en', 'name_ar', 'price'];
        foreach ($required as $col) {
            if (! in_array($col, $header, true)) {
                fclose($handle);

                return back()->withErrors(['file' => __('admin.import.missing_column', ['col' => $col])]);
            }
        }

        $created = 0;
        $updated = 0;
        $skipped = 0;
        $errors = [];
        $rowNum = 1;

        DB::beginTransaction();
        try {
            while (($row = fgetcsv($handle)) !== false) {
                $rowNum++;
                if (count(array_filter($row, fn ($v) => trim((string) $v) !== '')) === 0) {
                    continue;
                }

                $data = [];
                foreach ($header as $i => $key) {
                    $data[$key] = isset($row[$i]) ? trim((string) $row[$i]) : '';
                }

                try {
                    // Optional columns may be missing from the file entirely
                    $cell = fn (string $key) => $data[$key] ?? '';

                    $price = str_replace(',', '', $cell('price'));
                    $stock = $cell('stock_quantity');
                    if (! is_numeric($price) || (float) $price < 0) {
                        throw new \RuntimeException(__('validation.min.numeric', ['attribute' => 'price', 'min' => 0]));
                    }
                    if ($stock !== '' && (! is_numeric($stock) || (int) $stock < 0)) {
                        throw new \RuntimeException(__('validation.min.numeric', ['attribute' => 'stock_quantity', 'min' => 0]));
                    }

                    $categoryId = $cell('category_id') !== '' ? (int) $cell('category_id') : null;
                    if (! $categoryId && $cell('category_slug') !== '') {
                        $categoryId = Category::where('slug', $cell('category_slug'))->value('id');
                    }

                    $sku = $cell('sku');
                    $product = $sku !== ''
                        ? Product::where('sku', $sku)->first()
                        : null;

                    if (! $categoryId && ! $product) {
                        $categoryId = Category::query()->value('id');
                    }
                    if (! $categoryId && ! $product) {
                        throw new \RuntimeException(__('admin.import.no_category'));
                    }

                    // Only what the row actually says: an empty or missing cell keeps the saved value
                    // on update (re-importing without descriptions must not wipe them, nor reset stock)
                    $payload = array_filter([
                        'category_id' => $categoryId,
                        'name_en' => $cell('name_en'),
                        'name_ar' => $cell('name_ar'),
                        'price' => (float) $price,
                        'stock_quantity' => $stock !== '' ? (int) $stock : null,
                        'description_en' => $cell('description_en'),
                        'description_ar' => $cell('description_ar'),
                        'production_code' => $cell('production_code'),
                        'is_active' => $cell('is_active') === ''
                            ? null
                            : in_array(strtolower($cell('is_active')), ['1', 'true', 'yes', 'y'], true),
                    ], fn ($value) => $value !== null && $value !== '');

                    if ($product) {
                        $product->update($payload);
                        $updated++;
                    } else {
                        $payload += ['stock_quantity' => 0, 'is_active' => true];
                        if ($sku === '') {
                            $payload['sku'] = $this->skuGenerator->makeFromProductData(
                                $payload['name_en'],
                                null,
                                Category::find($categoryId),
                            );
                        } else {
                            $payload['sku'] = $sku;
                        }
                        Product::create($payload);
                        $created++;
                    }
                } catch (\Throwable $e) {
                    $skipped++;
                    if (count($errors) < 8) {
                        $errors[] = __('admin.import.row_error', ['row' => $rowNum, 'msg' => $e->getMessage()]);
                    }
                }
            }

            DB::commit();
        } catch (\Throwable $e) {
            DB::rollBack();
            fclose($handle);

            report($e);

            return back()->withErrors(['file' => __('admin.import.failed')]);
        }

        fclose($handle);

        $message = __('admin.import.done', [
            'created' => $created,
            'updated' => $updated,
            'skipped' => $skipped,
        ]);

        if ($errors) {
            return back()->with('success', $message)->with('import_errors', $errors);
        }

        return back()->with('success', $message);
    }
}
