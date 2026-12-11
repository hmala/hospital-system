<?php

namespace App\Http\Controllers;

use App\Models\Supplier;
use Illuminate\Http\Request;

class SupplierController extends Controller
{
    public function index(Request $request)
    {
        $showTrashed = $request->boolean('trashed');

        $suppliers = ($showTrashed ? Supplier::onlyTrashed() : Supplier::query())
            ->withCount(['purchases', 'returns'])
            ->orderBy('name')
            ->paginate(20)
            ->withQueryString();

        $totalSuppliersCount = Supplier::count();
        $trashedSuppliersCount = Supplier::onlyTrashed()->count();
        $suppliersWithPhoneCount = Supplier::whereNotNull('phone')->where('phone', '!=', '')->count();
        $suppliersWithEmailCount = Supplier::whereNotNull('email')->where('email', '!=', '')->count();

        return view('suppliers.index', compact(
            'suppliers',
            'showTrashed',
            'totalSuppliersCount',
            'trashedSuppliersCount',
            'suppliersWithPhoneCount',
            'suppliersWithEmailCount'
        ));
    }

    public function create()
    {
        return view('suppliers.create');
    }

    public function store(Request $request)
    {
        $validated = $this->validateSupplier($request);

        Supplier::create($validated);

        return redirect()->route('suppliers.index')->with('success', 'تم إضافة المورد بنجاح');
    }

    public function edit(Supplier $supplier)
    {
        return view('suppliers.edit', compact('supplier'));
    }

    public function update(Request $request, Supplier $supplier)
    {
        $validated = $this->validateSupplier($request);

        $supplier->update($validated);

        return redirect()->route('suppliers.index')->with('success', 'تم تحديث بيانات المورد بنجاح');
    }

    public function destroy(Supplier $supplier)
    {
        if ($supplier->isProtectedSystemSupplier()) {
            return redirect()->route('suppliers.index')
                ->with('error', 'لا يمكن حذف مورد نظامي مخصص للرصيد الافتتاحي أو البدائي.');
        }

        if ($supplier->purchases()->exists() || $supplier->returns()->exists()) {
            return redirect()->route('suppliers.index')
                ->with('error', 'لا يمكن حذف هذا المورد لوجود فواتير شراء أو سندات إرجاع مرتبطة به.');
        }

        $supplier->delete();

        return redirect()->route('suppliers.index')->with('success', 'تم حذف المورد بنجاح');
    }

    public function restore(int $id)
    {
        $supplier = Supplier::onlyTrashed()->findOrFail($id);
        $supplier->restore();

        return redirect()->route('suppliers.index', ['trashed' => 1])->with('success', 'تم استعادة المورد بنجاح');
    }

    private function validateSupplier(Request $request): array
    {
        return $request->validate([
            'name' => 'required|string|max:255',
            'contact_person' => 'nullable|string|max:255',
            'phone' => 'nullable|string|max:50',
            'email' => 'nullable|email|max:255',
            'address' => 'nullable|string|max:1000',
        ]);
    }
}
