<!DOCTYPE html>
<html>
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Return Pickup OTP</title>
</head>
<body style="margin: 0; padding: 0; background-color: #e5ddd5; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif;">

    <!-- Wrapper Table for Background -->
    <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="background-color: #e5ddd5; padding: 40px 10px;">
        <tr>
            <td align="center">

                <!-- Main Chat Container -->
                <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="max-width: 420px; background-color: #e5ddd5; border-radius: 16px; overflow: hidden; box-shadow: 0 4px 6px rgba(0,0,0,0.1);">

                    <!-- HEADER -->
                    <tr>
                        <td style="background-color: #075e54; padding: 16px; border-radius: 16px 16px 0 0;">
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0">
                                <tr>
                                    <td width="40" valign="middle">
                                        <div style="background-color: #67e8f9; width: 40px; height: 40px; border-radius: 50%; text-align: center; line-height: 40px; font-size: 18px;">
                                            📦
                                        </div>
                                    </td>
                                    <td valign="middle" style="padding-left: 12px;">
                                        <p style="margin: 0; color: #ffffff; font-size: 14px; font-weight: bold; line-height: 1.2;">PickUp Hub</p>
                                        <p style="margin: 0; color: #a7f3d0; font-size: 10px; line-height: 1.2;">online • secure channel</p>
                                    </td>
                                    <td align="right" valign="middle" style="color: #ffffff; font-size: 18px; font-weight: bold; letter-spacing: 2px;">
                                        •••
                                    </td>
                                </tr>
                            </table>
                        </td>
                    </tr>

                    <!-- CHAT BODY -->
                    <tr>
                        <td style="padding: 24px 16px; background-color: #e5ddd5;">

                            <!-- BUBBLE 1 -->
                            <table role="presentation" cellspacing="0" cellpadding="0" border="0" style="margin-bottom: 8px;">
                                <tr>
                                    <td style="background-color: #ffffff; padding: 10px 14px; border-radius: 12px; border-top-left-radius: 4px; font-size: 14px; color: #1e293b; box-shadow: 0 1px 2px rgba(0,0,0,0.05);">
                                        Hi <strong>{{ $agentName }}</strong> 👋
                                    </td>
                                </tr>
                            </table>

                            <!-- BUBBLE 2 -->
                            <table role="presentation" cellspacing="0" cellpadding="0" border="0" style="margin-bottom: 8px;">
                                <tr>
                                    <td style="background-color: #ffffff; padding: 10px 14px; border-radius: 12px; border-top-left-radius: 4px; font-size: 14px; color: #1e293b; box-shadow: 0 1px 2px rgba(0,0,0,0.05);">
                                        Your return pickup code for <strong style="color: #1d4ed8;">{{ $stationName }}</strong> is:
                                    </td>
                                </tr>
                            </table>

                            <!-- OTP BUBBLE -->
                            <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin-bottom: 8px;">
                                <tr>
                                    <td style="background-color: #ffffff; padding: 14px 16px; border-radius: 12px; border-top-left-radius: 4px; border: 1px solid #a7f3d0; box-shadow: 0 2px 4px rgba(0,0,0,0.05);">
                                        <p style="margin: 0 0 8px 0; font-size: 10px; font-weight: bold; text-transform: uppercase; letter-spacing: 1px; color: #059669;">One-Time Passcode</p>

                                        <!-- The OTP with user-select: all to make native copying easy -->
                                        <p style="margin: 0; font-family: 'Courier New', Courier, monospace; font-size: 32px; font-weight: 900; letter-spacing: 6px; color: #0f172a; user-select: all; -webkit-user-select: all; -moz-user-select: all; -ms-user-select: all;">{{ $otpCode }}</p>

                                        <p style="margin: 8px 0 0 0; font-size: 10px; color: #64748b;">
                                            👆 <strong>Tap and hold</strong> the code above to copy it.
                                        </p>

                                        <table role="presentation" width="100%" cellspacing="0" cellpadding="0" border="0" style="margin-top: 12px;">
                                            <tr>
                                                <td style="font-size: 10px; font-weight: 600; color: #e11d48;">
                                                    <span style="color: #f43f5e;">●</span> Expires in {{ $expiresInMinutes }} min
                                                </td>
                                                <td align="right" style="font-size: 9px; color: #94a3b8;">
                                                    Now
                                                </td>
                                            </tr>
                                        </table>
                                    </td>
                                </tr>
                            </table>

                            <!-- INSTRUCTIONS -->
                            <table role="presentation" cellspacing="0" cellpadding="0" border="0" style="margin-bottom: 8px;">
                                <tr>
                                    <td style="background-color: #ffffff; padding: 10px 14px; border-radius: 12px; border-top-left-radius: 4px; font-size: 12px; color: #334155; box-shadow: 0 1px 2px rgba(0,0,0,0.05);">
                                        🪪 Present code + valid ID to station staff at handover.
                                    </td>
                                </tr>
                            </table>

                            <!-- WARNING -->
                            <table role="presentation" cellspacing="0" cellpadding="0" border="0" style="margin-top: 8px;">
                                <tr>
                                    <td style="background-color: #fffbeb; padding: 8px 12px; border-radius: 12px; border-top-left-radius: 4px; border: 1px solid #fde68a; font-size: 10px; font-weight: 600; text-transform: uppercase; letter-spacing: 0.5px; color: #92400e;">
                                        🔒 Single use only • Do not share
                                    </td>
                                </tr>
                            </table>

                        </td>
                    </tr>
                </table>

            </td>
        </tr>
    </table>

</body>
</html>