<?php

namespace App\Http\Controllers\Admin\Api;

use App\Http\Controllers\Controller;
use App\Repositories\Admin\CertificateRepository;
use Illuminate\Http\Request;
use Illuminate\Http\JsonResponse;

class CertificateController extends Controller
{
    /**
     * Get evaluation certificate settings.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function evaluation_certificate_settings(Request $request): JsonResponse
    {
        // Call the evaluation_certificate_settings method from CertificateRepository.
        $rv = CertificateRepository::evaluation_certificate_settings($request);

        // Return the response as JSON with a status code of 200.
        return response()->json($rv, 200);
    }

    /**
     * Update evaluation certificate settings.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function evaluation_certificate_settings_update(Request $request): JsonResponse
    {
        // Call the evaluation_certificate_settings_update method from CertificateRepository.
        $rv = CertificateRepository::evaluation_certificate_settings_update($request);

        // Return the response as JSON with a status code of 200.
        return response()->json($rv, 200);
    }

    /**
     * Get evaluation certificates.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function evaluation_certificates(Request $request): JsonResponse
    {
        // Call the evaluation_certificates method from CertificateRepository.
        $rv = CertificateRepository::evaluation_certificates($request);

        // Return the response as JSON with a status code of 200.
        return response()->json($rv, 200);
    }

    /**
     * Get participant certificates.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function participant_certificates(Request $request): JsonResponse
    {
        // Call the participant_certificates method from CertificateRepository.
        $rv = CertificateRepository::participant_certificates($request);

        // Return the response as JSON with a status code of 200.
        return response()->json($rv, 200);
    }


    /**
     * Get awareness certificates.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function awareness_certificates(Request $request): JsonResponse
    {
        // Call the participant_certificates method from CertificateRepository.
        $rv = CertificateRepository::awareness_certificates($request);

        // Return the response as JSON with a status code of 200.
        return response()->json($rv, 200);
    }

    /**
     * Get certificate payments.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function certificate_payments(Request $request): JsonResponse
    {
        // Call the certificate_payments method from CertificateRepository.
        $rv = CertificateRepository::certificate_payments($request);

        // Return the response as JSON with a status code of 200.
        return response()->json($rv, 200);
    }

    /**
     * Give certificate access to a user.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function giveCertificateAccess(Request $request): JsonResponse
    {
        // Call the giveCertificateAccess method from CertificateRepository.
        $rv = CertificateRepository::giveCertificateAccess($request);

        // Return the response as JSON with the appropriate status code.
        return response()->json($rv, $rv['status']);
    }

    /**
     * Revoke certificate access from a user.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function revokeCertificateAccess(Request $request): JsonResponse
    {
        // Call the revokeCertificateAccess method from CertificateRepository.
        $rv = CertificateRepository::revokeCertificateAccess($request);

        // Return the response as JSON with the appropriate status code.
        return response()->json($rv, $rv['status']);
    }

    /**
     * Delete certificate payment record.
     *
     * @param \Illuminate\Http\Request $request
     * @return \Illuminate\Http\JsonResponse
     */
    public function delete_certificate_payment(Request $request): JsonResponse
    {
        // Call the delete_certificate_payment method from CertificateRepository.
        $rv = CertificateRepository::delete_certificate_payment($request);

        // Return the response as JSON with the appropriate status code.
        return response()->json($rv, $rv['status']);
    }

    public function regenerateAllAwarenessCertificates(Request $request): JsonResponse
    {
        $rv = CertificateRepository::regenerateAllAwarenessCertificates($request);
        return response()->json($rv, $rv['status']);
    }

    public function regenerateSingleAwarenessCertificate(Request $request): JsonResponse
    {
        $rv = CertificateRepository::regenerateSingleAwarenessCertificate($request);
        return response()->json($rv, $rv['status']);
    }
}
