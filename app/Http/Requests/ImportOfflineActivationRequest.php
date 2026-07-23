<?php

namespace App\Http\Requests;

use Illuminate\Foundation\Http\FormRequest;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\Validator;

class ImportOfflineActivationRequest extends FormRequest
{
    public function authorize(): bool
    {
        return true;
    }

    public function rules(): array
    {
        return [
            'activation_file' => [
                'required',
                'file',
                'max:64',
            ],
        ];
    }

    public function messages(): array
    {
        return [
            'activation_file.required' =>
                'يرجى اختيار ملف طلب التفعيل.',
            'activation_file.file' =>
                'ملف طلب التفعيل المرفوع غير صالح.',
            'activation_file.max' =>
                'يجب ألا يتجاوز ملف طلب التفعيل 64 كيلوبايت.',
        ];
    }

    public function withValidator(Validator $validator): void
    {
        $validator->after(function (Validator $validator): void {
            $file = $this->file('activation_file');

            if (
                $file instanceof UploadedFile
                && strtolower($file->getClientOriginalExtension())
                    !== 'doreq'
            ) {
                $validator->errors()->add(
                    'activation_file',
                    'يجب أن يكون امتداد ملف طلب التفعيل .doreq.',
                );
            }
        });
    }
}
