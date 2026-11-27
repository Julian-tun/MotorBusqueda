<?php

namespace App\Http\Requests;

class PdfUploadRequest extends ApiRequest
{
    /**
     * @return array<string, mixed>
     */
    public function rules(): array
    {
        return [
            'pdfFile' => [
                'required',
                'file',
                'mimes:pdf',
                'mimetypes:application/pdf,application/x-pdf',
                'max:'.(int) config('codice.pdf.upload_max_kb', 51200),
            ],
        ];
    }

    /**
     * @return array<string, string>
     */
    public function messages(): array
    {
        return [
            'pdfFile.required' => 'No se recibió el PDF correctamente.',
            'pdfFile.uploaded' => 'No se recibió el PDF correctamente (¿supera el tamaño máximo?).',
            'pdfFile.mimes' => 'El archivo debe ser un PDF.',
            'pdfFile.mimetypes' => 'El archivo debe ser un PDF.',
            'pdfFile.max' => 'El PDF supera el tamaño máximo de 50 MB.',
        ];
    }
}
