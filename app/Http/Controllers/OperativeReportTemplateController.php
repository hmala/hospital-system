<?php

namespace App\Http\Controllers;

use App\Models\OperativeReportTemplate;
use App\Models\SurgicalOperation;
use Illuminate\Http\Request;

class OperativeReportTemplateController extends Controller
{
    private function authorizeTemplateManagement(): void
    {
        $user = auth()->user();
        $allowed = $user && (
            $user->hasRole(['admin', 'admin-hsop', 'hospital_admin', 'super_admin'])
            || $user->can('edit surgeries')
            || $user->can('view surgeon station')
            || $user->can('manage surgical operations')
        );

        if (! $allowed) {
            abort(403, 'غير مصرح لك بإدارة قوالب التقارير والتشخيصات الجراحية.');
        }
    }

    public function index(Request $request)
    {
        $this->authorizeTemplateManagement();

        if (OperativeReportTemplate::count() === 0) {
            (new \Database\Seeders\OperativeReportTemplateSeeder)->run();
        }

        $search = trim((string) $request->input('search', ''));
        $status = $request->input('status', 'all');
        $category = trim((string) $request->input('category', ''));

        $query = OperativeReportTemplate::with('surgicalOperation')
            ->orderBy('category')
            ->orderBy('title_en');

        if ($search !== '') {
            $query->where(function ($q) use ($search) {
                $q->where('title_en', 'like', "%{$search}%")
                    ->orWhere('title_ar', 'like', "%{$search}%")
                    ->orWhere('category', 'like', "%{$search}%")
                    ->orWhere('body', 'like', "%{$search}%");
            });
        }

        if ($category !== '') {
            $query->where('category', $category);
        }

        if ($status === 'active') {
            $query->where('is_active', true);
        } elseif ($status === 'inactive') {
            $query->where('is_active', false);
        }

        $templates = $query->get();
        $surgicalOperations = SurgicalOperation::where('is_active', true)
            ->orderBy('category')
            ->orderBy('name')
            ->get(['id', 'name', 'category']);

        $categories = $surgicalOperations->pluck('category')
            ->merge(OperativeReportTemplate::whereNotNull('category')->distinct()->pluck('category'))
            ->filter()
            ->unique()
            ->sort()
            ->values();

        return view('operative_report_templates.index', compact(
            'templates',
            'surgicalOperations',
            'categories',
            'search',
            'category',
            'status'
        ));
    }

    public function store(Request $request)
    {
        $this->authorizeTemplateManagement();

        $validated = $request->validate([
            'title_en' => 'required|string|max:255',
            'title_ar' => 'nullable|string|max:255',
            'category' => 'nullable|string|max:255',
            'body' => 'required|string|max:20000',
            'surgical_operation_id' => 'nullable|exists:surgical_operations,id',
            'is_active' => 'nullable|boolean',
        ]);

        $category = isset($validated['category']) ? trim((string) $validated['category']) ?: null : null;
        if (! $category && ! empty($validated['surgical_operation_id'])) {
            $category = SurgicalOperation::where('id', $validated['surgical_operation_id'])->value('category');
        }

        OperativeReportTemplate::create([
            'title_en' => trim($validated['title_en']),
            'title_ar' => isset($validated['title_ar']) ? trim((string) $validated['title_ar']) ?: null : null,
            'category' => $category,
            'body' => $validated['body'],
            'surgical_operation_id' => $validated['surgical_operation_id'] ?? null,
            'is_active' => $request->boolean('is_active', true),
            'created_by' => auth()->id(),
        ]);

        return redirect()->route('operative-report-templates.index')
            ->with('success', 'تمت إضافة قالب التشخيص الجراحي بنجاح.');
    }

    public function update(Request $request, OperativeReportTemplate $operativeReportTemplate)
    {
        $this->authorizeTemplateManagement();

        $validated = $request->validate([
            'title_en' => 'required|string|max:255',
            'title_ar' => 'nullable|string|max:255',
            'category' => 'nullable|string|max:255',
            'body' => 'required|string|max:20000',
            'surgical_operation_id' => 'nullable|exists:surgical_operations,id',
            'is_active' => 'nullable|boolean',
        ]);

        $category = isset($validated['category']) ? trim((string) $validated['category']) ?: null : null;
        if (! $category && ! empty($validated['surgical_operation_id'])) {
            $category = SurgicalOperation::where('id', $validated['surgical_operation_id'])->value('category');
        }

        $operativeReportTemplate->update([
            'title_en' => trim($validated['title_en']),
            'title_ar' => isset($validated['title_ar']) ? trim((string) $validated['title_ar']) ?: null : null,
            'category' => $category,
            'body' => $validated['body'],
            'surgical_operation_id' => $validated['surgical_operation_id'] ?? null,
            'is_active' => $request->boolean('is_active', true),
        ]);

        return redirect()->route('operative-report-templates.index')
            ->with('success', 'تم تحديث قالب التشخيص الجراحي بنجاح.');
    }

    public function toggleStatus(OperativeReportTemplate $operativeReportTemplate)
    {
        $this->authorizeTemplateManagement();

        $operativeReportTemplate->update([
            'is_active' => ! $operativeReportTemplate->is_active,
        ]);

        return redirect()->route('operative-report-templates.index')
            ->with('success', $operativeReportTemplate->is_active ? 'تم تفعيل القالب.' : 'تم إيقاف القالب.');
    }

    public function destroy(OperativeReportTemplate $operativeReportTemplate)
    {
        $this->authorizeTemplateManagement();

        $operativeReportTemplate->delete();

        return redirect()->route('operative-report-templates.index')
            ->with('success', 'تم حذف القالب بنجاح.');
    }
}
