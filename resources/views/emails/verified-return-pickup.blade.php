<!DOCTYPE html>
<html lang="en">
<head>
  <meta charset="UTF-8" />
  <meta name="viewport" content="width=device-width, initial-scale=1.0" />
  <title>Verified Return Summary</title>
</head>
<body style="margin: 0; padding: 0; background-color: #f8fafc; font-family: -apple-system, BlinkMacSystemFont, 'Segoe UI', Roboto, Helvetica, Arial, sans-serif; color: #1e293b; -webkit-font-smoothing: antialiased;">
  @php
    $packageList = collect($packages ?? []);
    $derivedStations = $packageList
        ->map(fn ($pkg) => is_array($pkg) ? ($pkg['station_name'] ?? null) : ($pkg->station_name ?? null))
        ->filter()
        ->unique()
        ->implode(', ');
    $resolvedStation = trim((string) ($stationSummary ?? $stationName ?? $derivedStations)) ?: 'Unassigned Station';
    $resolvedAgentId = $agentIdDetails ?? $agentCode ?? null;
  @endphp

  <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="background-color: #f8fafc; margin: 0; padding: 24px 12px;">
    <tr>
      <td align="center">
        <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="max-width: 640px; background-color: #0d9488; border-radius: 18px; padding: 2px;">
          <tr>
            <td style="background-color: #ffffff; border-radius: 16px; overflow: hidden;">

              <!-- HEADER -->
              <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="background-color: #065f46;">
                <tr>
                  <td style="padding: 28px 24px; color: #ffffff;">
                    <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%">
                      <tr>
                        <td valign="middle">
                          <span style="display: inline-block; background-color: #047857; color: #d1fae5; border: 1px solid #34d399; border-radius: 999px; padding: 4px 12px; font-size: 11px; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase;">
                            &#10003; Handover Confirmed
                          </span>
                          <h1 style="margin: 12px 0 0 0; font-size: 24px; line-height: 1.25; font-weight: 700; color: #ffffff;">
                            Verified Return Summary
                          </h1>
                        </td>
                        <td valign="middle" align="right" width="64" style="padding-left: 12px;">
                          <div style="width: 52px; height: 52px; line-height: 52px; text-align: center; border-radius: 999px; background-color: #047857; border: 2px solid #6ee7b7; color: #a7f3d0; font-size: 24px; font-weight: 700;">
                            &#10003;
                          </div>
                        </td>
                      </tr>
                    </table>
                  </td>
                </tr>
              </table>

              <!-- BODY -->
              <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%">
                <tr>
                  <td style="padding: 24px;">

                    <!-- Info Grid Row 1: Station & Handover Agent -->
                    <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin-bottom: 12px;">
                      <tr>
                        <td valign="top" width="50%" style="padding-right: 6px;">
                          <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px;">
                            <tr>
                              <td style="padding: 14px;">
                                <div style="font-size: 10px; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; color: #64748b;">
                                  Station
                                </div>
                                <div style="margin-top: 6px; font-size: 14px; font-weight: 600; color: #0f172a;">
                                  {{ $resolvedStation }}
                                </div>
                              </td>
                            </tr>
                          </table>
                        </td>
                        <td valign="top" width="50%" style="padding-left: 6px;">
                          <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px;">
                            <tr>
                              <td style="padding: 14px;">
                                <div style="font-size: 10px; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; color: #64748b;">
                                  Handover Agent
                                </div>
                                <div style="margin-top: 6px; font-size: 14px; font-weight: 600; color: #0f172a;">
                                  {{ $agentName ?? '—' }}
                                  @if(!empty($resolvedAgentId))
                                    <span style="font-weight: 400; color: #64748b;">(ID: {{ $resolvedAgentId }})</span>
                                  @endif
                                </div>
                              </td>
                            </tr>
                          </table>
                        </td>
                      </tr>
                    </table>

                    <!-- Info Grid Row 2: Verified At & Total Packages -->
                    <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin-bottom: 24px;">
                      <tr>
                        <td valign="top" width="50%" style="padding-right: 6px;">
                          <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="background-color: #f8fafc; border: 1px solid #e2e8f0; border-radius: 10px;">
                            <tr>
                              <td style="padding: 14px;">
                                <div style="font-size: 10px; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; color: #64748b;">
                                  Verified At
                                </div>
                                <div style="margin-top: 6px; font-size: 14px; font-weight: 600; color: #0f172a;">
                                  {{ $verifiedAt ?? '—' }}
                                </div>
                              </td>
                            </tr>
                          </table>
                        </td>
                        <td valign="top" width="50%" style="padding-left: 6px;">
                          <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="background-color: #ecfdf5; border: 1px solid #a7f3d0; border-radius: 10px;">
                            <tr>
                              <td style="padding: 14px;">
                                <div style="font-size: 10px; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; color: #059669;">
                                  Total Packages
                                </div>
                                <div style="margin-top: 4px; font-size: 22px; font-weight: 800; color: #047857;">
                                  {{ $totalPackages ?? $packageList->count() }}
                                  <span style="font-size: 12px; font-weight: 500; color: #059669;">item(s)</span>
                                </div>
                              </td>
                            </tr>
                          </table>
                        </td>
                      </tr>
                    </table>

                    <!-- Package Manifest Heading -->
                    <div style="margin-bottom: 10px; font-size: 11px; font-weight: 700; letter-spacing: 0.08em; text-transform: uppercase; color: #64748b;">
                      &#128230; Package Manifest
                    </div>

                    <!-- Packages Table -->
                    <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="border: 1px solid #e2e8f0; border-radius: 10px; border-collapse: separate; border-spacing: 0; overflow: hidden;">
                      <thead>
                        <tr style="background-color: #f8fafc;">
                          <th align="left" style="padding: 10px 14px; font-size: 11px; font-weight: 700; letter-spacing: 0.06em; text-transform: uppercase; color: #64748b; border-bottom: 1px solid #e2e8f0;">
                            Tracking Number
                          </th>
                          <th align="left" style="padding: 10px 14px; font-size: 11px; font-weight: 700; letter-spacing: 0.06em; text-transform: uppercase; color: #64748b; border-bottom: 1px solid #e2e8f0;">
                            Station
                          </th>
                        </tr>
                      </thead>
                      <tbody style="background-color: #ffffff;">
                        @forelse($packageList as $pkg)
                          @php
                            $rowTracking = is_array($pkg) ? ($pkg['tracking_number'] ?? '') : ($pkg->tracking_number ?? '');
                            $rowStation = is_array($pkg) ? ($pkg['station_name'] ?? $resolvedStation) : ($pkg->station_name ?? $resolvedStation);
                          @endphp
                          <tr>
                            <td style="padding: 11px 14px; border-bottom: 1px solid #f1f5f9;">
                              <span style="display: inline-block; background-color: #eef2ff; color: #3730a3; border: 1px solid #c7d2fe; border-radius: 6px; padding: 3px 8px; font-family: ui-monospace, SFMono-Regular, Menlo, Monaco, Consolas, monospace; font-size: 12px; font-weight: 700;">
                                {{ $rowTracking }}
                              </span>
                            </td>
                            <td style="padding: 11px 14px; font-size: 13px; color: #475569; border-bottom: 1px solid #f1f5f9;">
                              {{ $rowStation }}
                            </td>
                          </tr>
                        @empty
                          <tr>
                            <td colspan="2" style="padding: 14px; text-align: center; font-size: 13px; color: #64748b;">
                              No packages listed in this handover.
                            </td>
                          </tr>
                        @endforelse
                      </tbody>
                    </table>

                    <!-- Footer Note -->
                    <table role="presentation" cellpadding="0" cellspacing="0" border="0" width="100%" style="margin-top: 24px; border-top: 1px dashed #cbd5e1;">
                      <tr>
                        <td align="center" style="padding-top: 16px; font-size: 11px; font-style: italic; color: #64748b;">
                          This is an automated system receipt. Valid ID was verified upon physical handover.
                        </td>
                      </tr>
                    </table>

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