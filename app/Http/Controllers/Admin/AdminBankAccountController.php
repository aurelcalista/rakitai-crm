<?php

namespace App\Http\Controllers\Admin;

use App\Http\Controllers\Controller;
use App\Models\BankAccount;
use App\Models\PaymentMethod;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class AdminBankAccountController extends Controller
{
    public function index(): View
    {
        $pageTitle = 'Rekening Bank & Metode Pembayaran';
        $bankAccounts = BankAccount::orderBy('bank_name')->get();
        $paymentMethods = PaymentMethod::orderBy('sort_order')->orderBy('id')->get();
        return view('admin.bank_account.index', compact('pageTitle', 'bankAccounts', 'paymentMethods'));
    }

    public function store(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'method_type'      => 'nullable|string|in:bank_transfer,offline_cash,virtual_account,qris,ewallet,online_gateway',
            'bank_name'        => 'required|string|max:100',
            'account_number'   => 'required|string|max:50',
            'account_name'     => 'required|string|max:200',
            'institution_name' => 'nullable|string|max:200',
            'notes'            => 'nullable|string|max:500',
            'is_active'        => 'nullable',
        ]);

        $isActive = true;
        if ($request->has('is_active')) {
            $isActive = in_array($request->is_active, [1, '1', true, 'true', 'Aktif', 'aktif', 'on'], true);
        }

        BankAccount::create([
            'method_type'      => $validated['method_type'] ?? 'bank_transfer',
            'bank_name'        => trim($validated['bank_name']),
            'account_number'   => trim($validated['account_number']),
            'account_name'     => trim($validated['account_name']),
            'institution_name' => !empty($validated['institution_name']) ? trim($validated['institution_name']) : null,
            'notes'            => !empty($validated['notes']) ? trim($validated['notes']) : null,
            'is_active'        => $isActive,
        ]);

        return redirect()->route('admin.bank-accounts.index')->with('success', 'Rekening bank ' . $validated['bank_name'] . ' berhasil ditambahkan.');
    }

    public function update(Request $request, $id): RedirectResponse
    {
        $validated = $request->validate([
            'method_type'      => 'nullable|string|in:bank_transfer,offline_cash,virtual_account,qris,ewallet,online_gateway',
            'bank_name'        => 'required|string|max:100',
            'account_number'   => 'required|string|max:50',
            'account_name'     => 'required|string|max:200',
            'institution_name' => 'nullable|string|max:200',
            'notes'            => 'nullable|string|max:500',
            'is_active'        => 'nullable',
        ]);

        $bankAccount = BankAccount::findOrFail($id);

        $updateData = [
            'method_type'      => $validated['method_type'] ?? $bankAccount->method_type ?? 'bank_transfer',
            'bank_name'        => trim($validated['bank_name']),
            'account_number'   => trim($validated['account_number']),
            'account_name'     => trim($validated['account_name']),
            'institution_name' => array_key_exists('institution_name', $validated)
                ? (!empty($validated['institution_name']) ? trim($validated['institution_name']) : null)
                : $bankAccount->institution_name,
            'notes'            => !empty($validated['notes']) ? trim($validated['notes']) : null,
        ];

        if ($request->has('is_active')) {
            $updateData['is_active'] = in_array($request->is_active, [1, '1', true, 'true', 'Aktif', 'aktif', 'on'], true);
        }

        $bankAccount->update($updateData);

        return redirect()->route('admin.bank-accounts.index')->with('success', 'Rekening bank ' . $bankAccount->bank_name . ' berhasil diperbarui.');
    }

    public function destroy($id): RedirectResponse
    {
        $bankAccount = BankAccount::findOrFail($id);
        $name = $bankAccount->bank_name . ' (' . $bankAccount->account_number . ')';

        // Validasi: Cegah penghapusan jika nomor rekening sudah pernah digunakan dalam riwayat transaksi
        $isUsedInTransaksi = \App\Models\Transaksi::where('notes', 'like', "%{$bankAccount->account_number}%")
            ->orWhere('detail_pembayaran', 'like', "%{$bankAccount->account_number}%")
            ->exists();

        if ($isUsedInTransaksi) {
            return redirect()->route('admin.bank-accounts.index')->with(
                'error',
                "Rekening {$name} tidak dapat dihapus karena sudah tercatat dalam riwayat transaksi PMB. Silakan nonaktifkan status rekening agar tidak tampil pada calon mahasiswa baru."
            );
        }

        $bankAccount->delete();

        return redirect()->route('admin.bank-accounts.index')->with('success', "Rekening bank {$name} berhasil dihapus.");
    }

    public function toggleStatus($id): RedirectResponse
    {
        $bankAccount = BankAccount::findOrFail($id);
        $bankAccount->update(['is_active' => !$bankAccount->is_active]);
        $status = $bankAccount->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()->route('admin.bank-accounts.index')->with('success', "Status rekening {$bankAccount->bank_name} berhasil {$status}.");
    }

    /**
     * Toggle active/inactive state of a payment method (Online, Bank Transfer, Offline/Kasir).
     */
    public function togglePaymentMethod(PaymentMethod $paymentMethod): RedirectResponse
    {
        $paymentMethod->update(['is_active' => !$paymentMethod->is_active]);
        $status = $paymentMethod->is_active ? 'diaktifkan' : 'dinonaktifkan';

        return redirect()->route('admin.bank-accounts.index')
            ->with('success', "Metode pembayaran '{$paymentMethod->name}' berhasil {$status}.");
    }

    /**
     * Store a new custom payment method if needed by Admin.
     */
    public function storePaymentMethod(Request $request): RedirectResponse
    {
        $validated = $request->validate([
            'code'             => 'required|string|max:50|alpha_dash|unique:payment_methods,code',
            'name'             => 'required|string|max:120',
            'category'         => 'required|in:online,manual,offline',
            'institution_name' => 'nullable|string|max:200',
            'description'      => 'nullable|string|max:500',
            'instructions'     => 'nullable|string|max:1000',
            'requires_proof'   => 'nullable|boolean',
            'is_active'        => 'nullable',
        ]);

        PaymentMethod::create([
            'code'             => strtolower(trim($validated['code'])),
            'name'             => trim($validated['name']),
            'category'         => $validated['category'],
            'institution_name' => $validated['institution_name'] ?? 'Universitas Catur Insan Cendekia (UCIC)',
            'description'      => $validated['description'] ?? null,
            'instructions'     => $validated['instructions'] ?? null,
            'requires_proof'   => $request->boolean('requires_proof'),
            'is_active'        => $request->has('is_active') ? $request->boolean('is_active') : true,
            'sort_order'       => ((int) PaymentMethod::max('sort_order')) + 1,
        ]);

        return redirect()->route('admin.bank-accounts.index')
            ->with('success', "Metode pembayaran '{$validated['name']}' berhasil ditambahkan.");
    }

    /**
     * Update payment method settings (name, instructions, institution, status).
     */
    public function updatePaymentMethod(Request $request, PaymentMethod $paymentMethod): RedirectResponse
    {
        $validated = $request->validate([
            'name'             => 'required|string|max:120',
            'institution_name' => 'nullable|string|max:200',
            'description'      => 'nullable|string|max:500',
            'instructions'     => 'nullable|string|max:1000',
            'requires_proof'   => 'nullable|boolean',
            'is_active'        => 'nullable',
        ]);

        $paymentMethod->update([
            'name'             => trim($validated['name']),
            'institution_name' => $validated['institution_name'] ?? $paymentMethod->institution_name,
            'description'      => $validated['description'] ?? null,
            'instructions'     => $validated['instructions'] ?? null,
            'requires_proof'   => $request->boolean('requires_proof'),
            'is_active'        => $request->has('is_active') ? $request->boolean('is_active') : $paymentMethod->is_active,
        ]);

        return redirect()->route('admin.bank-accounts.index')
            ->with('success', "Pengaturan metode pembayaran '{$paymentMethod->name}' berhasil diperbarui.");
    }
}
