<!doctype html>
<html lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Email Verification Code</title>
    <style>
        body {
            font-family: 'Segoe UI', Tahoma, Geneva, Verdana, sans-serif;
            line-height: 1.6;
            color: #333;
            max-width: 600px;
            margin: 0 auto;
            padding: 20px;
            background-color: #f4f4f4;
        }
        .container {
            background-color: #ffffff;
            padding: 30px;
            border-radius: 10px;
            box-shadow: 0 0 20px rgba(0,0,0,0.1);
        }
        .header {
            text-align: center;
            margin-bottom: 30px;
        }
        .logo {
            font-size: 28px;
            font-weight: bold;
            color: #2c3e50;
            margin-bottom: 10px;
        }
        .logo-image {
            max-width: 180px;
            max-height: 70px;
            height: auto;
            width: auto;
            margin-bottom: 20px;
            display: block;
            margin-left: auto;
            margin-right: auto;
            border: none;
            outline: none;
        }
        .brand-header {
            text-align: center;
            margin-bottom: 30px;
            padding: 20px 0;
        }
        .title {
            font-size: 24px;
            color: #2c3e50;
            margin-bottom: 20px;
        }
        .otp-container {
            background-color: #f8f9fa;
            border: 2px dashed #007bff;
            border-radius: 8px;
            padding: 20px;
            text-align: center;
            margin: 30px 0;
        }
        .otp-code {
            font-size: 36px;
            font-weight: bold;
            color: #007bff;
            letter-spacing: 8px;
            margin: 10px 0;
            font-family: 'Courier New', monospace;
        }
        .otp-label {
            font-size: 14px;
            color: #6c757d;
            margin-bottom: 10px;
        }
        .expiry-info {
            background-color: #fff3cd;
            border: 1px solid #ffeaa7;
            border-radius: 5px;
            padding: 15px;
            margin: 20px 0;
            color: #856404;
        }
        .instructions {
            background-color: #e7f3ff;
            border-left: 4px solid #007bff;
            padding: 15px;
            margin: 20px 0;
        }
        .security-note {
            background-color: #f8d7da;
            border: 1px solid #f5c6cb;
            border-radius: 5px;
            padding: 15px;
            margin: 20px 0;
            color: #721c24;
        }
        .footer {
            text-align: center;
            margin-top: 30px;
            padding-top: 20px;
            border-top: 1px solid #eee;
            color: #6c757d;
            font-size: 14px;
        }
        .button {
            display: inline-block;
            padding: 12px 24px;
            background-color: #007bff;
            color: white;
            text-decoration: none;
            border-radius: 5px;
            margin: 10px 0;
        }
        .highlight {
            color: #007bff;
            font-weight: bold;
        }
        .brand-header-inline {
            text-align: center;
            margin-bottom: 5px;
            padding: 5px 0;
        }
        .logo-image-inline {
            display: block;
            max-width: 180px;
            max-height: 70px;
            width: auto;
            height: auto;
            margin: 0 auto;
            border: none;
        }
        .logo-text-inline {
            font-size: 28px;
            font-weight: bold;
            color: #2c3e50;
        }
        .security-list {
            margin: 10px 0;
            padding-left: 20px;
        }
        .footer-disclaimer {
            margin-top: 20px;
            font-size: 12px;
            color: #999;
        }
    </style>
</head>
<body>
    <div class="container">
        <div class="brand-header brand-header-inline">
            <table width="100%" cellpadding="0" cellspacing="0" border="0">
                <tr>
                    <td align="center">
                        @if(isset($logoUrl) && $logoUrl)
                            <img src="{{ $logoUrl }}" alt="{{ env('APP_NAME', 'RaiDOT') }} Logo" class="logo-image-inline">
                        @else
                            <div class="logo-text-inline"> {{ env('APP_NAME', 'RaiDOT') }} </div>
                        @endif
                    </td>
                </tr>
            </table>
        </div>

        <div class="header"><h1 class="title">Email Verification Required</h1></div>

        <p>Hello <strong>{{ $userName }}</strong>,</p>
        <p>Thank you for registering with {{ env('APP_NAME', 'RaiDOT') }}! To complete your account setup and ensure the security of your account, please verify your email address using the verification code below.</p>

        <div class="otp-container">
            <div class="otp-label">Your Verification Code</div>
            <div class="otp-code">{{ $otpCode }}</div>
        </div>

        <div class="expiry-info">
            <strong>⏰ Important:</strong> This verification code will expire in <span class="highlight">{{ $expiryMinutes }} minutes</span>.
        </div>

        <div class="instructions">
            <h3>How to verify your email:</h3>
            <ol>
                <li>Copy the verification code above</li>
                <li>Return to the verification page in your browser</li>
                <li>Enter the code in the verification field</li>
                <li>Click "Verify Email" to complete the process</li>
            </ol>
        </div>

        <div class="security-note">
            <strong>🔒 Security Notice:</strong>
            <ul class="security-list">
                <li>Never share this code with anyone</li>
                <li>{{ env('APP_NAME') }} will never ask for this code via phone or email</li>
                <li>If you didn't request this verification, please ignore this email</li>
                <li>This code can only be used once</li>
            </ul>
        </div>

        <p>If you're having trouble with verification or didn't request this code, please contact our support team.</p>

        <div class="footer">
            <p>This email was sent from {{ env('APP_NAME', 'RaiDOT') }}<br>
            If you have any questions, please contact us at {{ env('MAIL_FROM_ADDRESS') }}</p>
            <p class="footer-disclaimer">This is an automated message. Please do not reply to this email.</p>
        </div>
    </div>
</body>
</html>
