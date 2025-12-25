<?php

namespace App\Services\Awareness;

use App\Models\AwarenessCertificates;
use App\Models\CertificateSettings;
use Barryvdh\DomPDF\Facade\Pdf;

class AwarenessCertificateService
{
    public static function prepareCertificateData($user, $awareness, $completionDate = null): array
    {
        $certificate_data = [];
        $certificate_data['user'] = $user;
        $certificate_data['cert_settings'] = CertificateSettings::where('type', 'awareness')->first();
        $certificate_data['completion_date'] = $completionDate;

        if ($certificate_data['cert_settings'] != null) {
            $certificate_data['cert_settings'] = $certificate_data['cert_settings']->toArray();
            $certificate_data['cert_settings']['description_letter'] = str_replace('[--Evaluation--]', '<strong>' . $awareness['title'] . '</strong>', $certificate_data['cert_settings']['description_letter']);
            $dateToUse = $completionDate ? date('d M, Y', strtotime($completionDate)) : date('d M, Y');
            $certificate_data['cert_settings']['description_letter'] = str_replace('[--Date--]', '<strong>' . $dateToUse . '</strong>', $certificate_data['cert_settings']['description_letter']);
        }
        return $certificate_data;
    }

public static function generateCertificatePDF(array $certificate_data, $awareness): array
{
    if (!file_exists(public_path('storage/media/certificate')))
        mkdir(public_path('storage/media/certificate'), 0777, true);

    $pdf = Pdf::loadView('pdf.certificate_awareness_evaluation', $certificate_data);
    $pdf->setPaper('a3', 'landscape');

    $sanitizedTitle = preg_replace('/[^A-Za-z0-9\-_\s]/', '', $awareness->title);
    $sanitizedTitle = preg_replace('/\s+/', '_', trim($sanitizedTitle));

    $userId = $certificate_data['user']->_id;
    $pdfName = 'Certificate-' . $sanitizedTitle . '-' . $userId . '.pdf';
    $pdfPath = public_path('storage/media/certificate/' . $pdfName);
    $pdf->save($pdfPath);

    if (!file_exists($pdfPath)) throw new \Exception("Failed to save PDF file: " . $pdfPath);

    unset($pdf, $certificate_data);
    if (function_exists('gc_collect_cycles')) gc_collect_cycles();

    return ['pdfName' => $pdfName,'pdfPath' => $pdfPath];
}

    public static function saveCertificateRecord($awareness, $user, string $pdfName, $completionDate = null): void
    {
        $existingCertificate = AwarenessCertificates::where('awareness_id', $awareness->_id)->where('user_id', $user->_id)->first();
        if ($existingCertificate == null) {
            AwarenessCertificates::create([
                'awareness_id' => $awareness->_id,
                'user_id' => $user->_id,
                'full_name' => $user->name,
                'email' => $user->email,
                'file_path' => $pdfName,
                'created_at' => $completionDate ?: now(),
                'updated_at' => now()
            ]);
        } else {
            if ($existingCertificate->file_path !== $pdfName) {
                $oldFilePath = public_path('storage/media/certificate/' . $existingCertificate->file_path);
                if (file_exists($oldFilePath)) {
                    unlink($oldFilePath);
                }
            }
            $existingCertificate->file_path = $pdfName;
            if ($completionDate) $existingCertificate->created_at = $completionDate;
            $existingCertificate->updated_at = now();
            $existingCertificate->save();
        }
    }
}