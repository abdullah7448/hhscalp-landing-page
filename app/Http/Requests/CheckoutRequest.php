<?php

namespace App\Http\Requests;

use App\Support\Phone;
use Illuminate\Foundation\Http\FormRequest;

class CheckoutRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    protected function prepareForValidation(): void
    {
        $this->merge([
            'name' => is_string($this->name) ? trim(preg_replace('/\s+/u', ' ', $this->name)) : $this->name,
            'address' => is_string($this->address) ? trim($this->address) : $this->address,
            'phone' => is_string($this->phone) ? (Phone::normalize($this->phone) ?? $this->phone) : $this->phone,
        ]);
    }

    public function rules(): array
    {
        return [
            'name' => ['required', 'string', 'min:2', 'max:120'],
            'phone' => ['required', 'string', 'regex:/^01[3-9]\d{8}$/'],
            'address' => ['required', 'string', 'min:8', 'max:500'],
            'note' => ['nullable', 'string', 'max:500'],
            'product_id' => ['required', 'integer'],
            'package_id' => ['required', 'integer'],
            'quantity' => ['required', 'integer', 'min:1', 'max:50'],
            'idempotency_key' => ['required', 'string', 'regex:/^[A-Za-z0-9\-]{16,64}$/'],
            'draft_key' => ['nullable', 'string', 'max:64'],
        ];
    }

    public function messages(): array
    {
        return [
            'name.required' => 'অনুগ্রহ করে আপনার নাম লিখুন।',
            'name.min' => 'অনুগ্রহ করে আপনার পূর্ণ নাম লিখুন।',
            'phone.required' => 'মোবাইল নম্বর দিন।',
            'phone.regex' => 'সঠিক ১১ ডিজিটের মোবাইল নম্বর দিন (01 দিয়ে শুরু)।',
            'address.required' => 'অনুগ্রহ করে সম্পূর্ণ ঠিকানা লিখুন।',
            'address.min' => 'অনুগ্রহ করে বিস্তারিত ঠিকানা লিখুন (এলাকা, থানা, জেলা)।',
        ];
    }
}
