@extends('layouts.app')

@section('content')
<div class="container-fluid py-4" dir="rtl">
    <div class="row mb-4">
        <div class="col-12">
            <div class="card border-0 shadow-lg" style="background: linear-gradient(135deg, #667eea 0%, #764ba2 100%); border-radius: 20px;">
                <div class="card-body p-4 text-white">
                    <div class="d-flex justify-content-between align-items-center">
                        <div>
                            <h2 class="mb-1 fw-bold">
                                <i class="fas fa-edit me-3"></i>تعديل بيانات المورد
                            </h2>
                            <p class="mb-0 opacity-75">{{ $supplier->name }}</p>
                        </div>
                        <div class="text-end">
                            <a href="{{ route('suppliers.index') }}" class="btn btn-light px-4 py-2 rounded-pill">
                                <i class="fas fa-arrow-right me-2"></i>رجوع للقائمة
                            </a>
                        </div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <div class="row">
        <div class="col-12">
            <form method="POST" action="{{ route('suppliers.update', $supplier) }}">
                @csrf
                @method('PUT')

                <div class="card border-0 shadow-lg mb-4" style="border-radius: 15px;">
                    <div class="card-header bg-light border-0" style="border-radius: 15px 15px 0 0;">
                        <h5 class="mb-0 fw-bold"><i class="fas fa-info-circle text-primary me-2"></i>المعلومات الأساسية</h5>
                    </div>
                    <div class="card-body p-4">
                        <div class="row g-4">
                            <div class="col-md-6">
                                <div class="form-floating">
                                    <input type="text" name="name" class="form-control" id="nameInput" placeholder="اسم المورد" value="{{ old('name', $supplier->name) }}" required>
                                    <label for="nameInput">اسم المورد <span class="text-danger">*</span></label>
                                    @error('name') <div class="text-danger mt-1 small">{{ $message }}</div> @enderror
                                </div>
                            </div>

                            <div class="col-md-6">
                                <div class="form-floating">
                                    <input type="text" name="contact_person" class="form-control" id="contactPersonInput" placeholder="المسؤول" value="{{ old('contact_person', $supplier->contact_person) }}">
                                    <label for="contactPersonInput">المسؤول</label>
                                    @error('contact_person') <div class="text-danger mt-1 small">{{ $message }}</div> @enderror
                                </div>
                            </div>

                            <div class="col-md-6">
                                <div class="form-floating">
                                    <input type="text" name="phone" class="form-control" id="phoneInput" placeholder="الهاتف" value="{{ old('phone', $supplier->phone) }}">
                                    <label for="phoneInput">الهاتف</label>
                                    @error('phone') <div class="text-danger mt-1 small">{{ $message }}</div> @enderror
                                </div>
                            </div>

                            <div class="col-md-6">
                                <div class="form-floating">
                                    <input type="email" name="email" class="form-control" id="emailInput" placeholder="البريد الإلكتروني" value="{{ old('email', $supplier->email) }}">
                                    <label for="emailInput">البريد الإلكتروني</label>
                                    @error('email') <div class="text-danger mt-1 small">{{ $message }}</div> @enderror
                                </div>
                            </div>

                            <div class="col-12">
                                <div class="form-floating">
                                    <textarea name="address" class="form-control" id="addressInput" placeholder="العنوان" style="height: 100px;">{{ old('address', $supplier->address) }}</textarea>
                                    <label for="addressInput">العنوان</label>
                                    @error('address') <div class="text-danger mt-1 small">{{ $message }}</div> @enderror
                                </div>
                            </div>
                        </div>
                    </div>
                </div>

                <div class="d-flex justify-content-end gap-2">
                    <a href="{{ route('suppliers.index') }}" class="btn btn-light border px-4 rounded-pill">إلغاء</a>
                    <button type="submit" class="btn btn-primary px-5 rounded-pill fw-bold">
                        <i class="fas fa-save me-2"></i>حفظ التعديلات
                    </button>
                </div>
            </form>
        </div>
    </div>
</div>
@endsection
