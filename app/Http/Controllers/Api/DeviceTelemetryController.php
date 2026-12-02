<?php

namespace App\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Models\Device;
use App\Models\DeviceCommand;
use App\Models\OperationSession;
use App\Models\User;
use App\Services\IoT\IoTService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class DeviceTelemetryController extends Controller
{
    private const SIGNATURE_TTL_SECONDS = 300;

    /**
     * Authenticate device via X-Device-Key (case-sensitive constant-time check)
     * and verify HMAC-SHA256 + anti-replay timestamp when IOT_WEBHOOK_SECRET is configured.
     *
     * @return array{0: ?Device, 1: ?JsonResponse}
     */
    private function authenticateDevice(Request $request): array
    {
        $apiKey = $request->header('X-Device-Key') ?? $request->input('api_key');

        if (! is_string($apiKey) || $apiKey === '') {
            return [null, response()->json(['error' => 'API Key wajib disertakan pada header X-Device-Key.'], 401)];
        }

        $device = Device::where('api_key', $apiKey)->with('configuration')->first();
        if (! $device || ! hash_equals((string) $device->api_key, $apiKey)) {
            return [null, response()->json(['error' => 'Perangkat tidak terdaftar.'], 403)];
        }

        $webhookSecret = (string) config('services.iot.webhook_secret', '');
        if ($webhookSecret !== '') {
            $timestamp = $request->header('X-Device-Timestamp');
            $signature = $request->header('X-Device-Signature');

            if (! is_string($timestamp) || ! ctype_digit($timestamp)) {
                return [null, response()->json(['error' => 'Header X-Device-Timestamp wajib berupa Unix timestamp yang valid.'], 401)];
            }

            if (abs(now()->timestamp - (int) $timestamp) > self::SIGNATURE_TTL_SECONDS) {
                return [null, response()->json(['error' => 'Timestamp permintaan sudah kedaluwarsa.'], 401)];
            }

            if (! is_string($signature) || $signature === '') {
                return [null, response()->json(['error' => 'Header X-Device-Signature wajib disertakan.'], 401)];
            }

            $expectedSignature = hash_hmac('sha256', "{$timestamp}.{$request->getContent()}", $webhookSecret);
            if (! hash_equals($expectedSignature, strtolower($signature))) {
                return [null, response()->json(['error' => 'Signature perangkat tidak valid.'], 401)];
            }
        }

        return [$device, null];
    }

    /**
     * Ingest telemetry from ESP32.
     *
     * Authentication: header X-Device-Key (plus X-Device-Timestamp & X-Device-Signature when IOT_WEBHOOK_SECRET is set).
     *
     * Flow:
     *  1. Authenticate device via API key (+ optional HMAC signature).
     *  2. Validate incoming telemetry payload.
     *  3. Detect first-online / reconnect → auto-queue SET_TEMP_LIMIT + SET_TIMER.
     *  4. Process telemetry via IoTService (saves sensor_readings, updates device).
     *  5. Dequeue oldest pending command and return it in response.
     */
    public function ingest(Request $request, IoTService $iotService): JsonResponse
    {
        // --- 1. AUTHENTICATE ---
        [$device, $authError] = $this->authenticateDevice($request);
        if ($authError) {
            return $authError;
        }

        // --- 2. VALIDATE PAYLOAD ---
        try {
            $validated = $request->validate([
                'temperature'          => ['required', 'numeric', 'min:-50', 'max:150'],
                'weight'               => ['required', 'numeric', 'min:0', 'max:50000'],
                'weight_unit'          => ['nullable', 'in:g,kg'],
                'motor_state'          => ['required', 'boolean'],
                'heater_state'         => ['required', 'boolean'],
                'timer_remaining_sec'  => ['required', 'integer', 'min:0'],
                'sensor_status'        => ['nullable', 'array'],
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'error'   => 'Data telemetri tidak valid.',
                'details' => $e->errors(),
            ], 422);
        }

        // Normalisasi satuan berat ke kilogram (ESP32 testing.ino mengirim weightFilteredGrams dalam gram)
        $rawWeight = (float) $validated['weight'];
        $weightUnit = $validated['weight_unit'] ?? null;
        if ($weightUnit === 'g' || ($weightUnit === null && $rawWeight > 100)) {
            $validated['weight'] = round($rawWeight / 1000, 3);
        }

        // --- 3. DETECT RECONNECT → AUTO-QUEUE CONFIG SYNC ---
        // Threshold: device considered "newly online" if last heartbeat was >10 min ago (or never).
        $isNewlyOnline = is_null($device->last_heartbeat_at)
            || $device->last_heartbeat_at->diffInMinutes(now()) >= 10;

        if ($isNewlyOnline && $device->configuration) {
            $cfg = $device->configuration;

            // Only queue if no other queued commands exist (avoid flooding the queue)
            $hasQueuedCommands = DeviceCommand::where('device_id', $device->id)
                ->where('status', 'queued')
                ->exists();

            if (! $hasQueuedCommands) {
                // Queue SET_TEMP_LIMIT first (will be sent on this response)
                DeviceCommand::create([
                    'device_id'    => $device->id,
                    'command_type' => 'SET_TEMP_LIMIT',
                    'parameters'   => [
                        'min_temp' => (float) $cfg->min_temp_limit,
                        'max_temp' => (float) $cfg->max_temp_limit,
                    ],
                    'issued_by' => null, // system-generated
                    'status'    => 'queued',
                ]);

                // Queue SET_TIMER second (will be sent on the next telemetry cycle)
                DeviceCommand::create([
                    'device_id'    => $device->id,
                    'command_type' => 'SET_TIMER',
                    'parameters'   => [
                        'timer_minutes' => (int) $cfg->default_timer_minutes,
                    ],
                    'issued_by' => null, // system-generated
                    'status'    => 'queued',
                ]);
            }
        }

        // --- 4. PROCESS TELEMETRY ---
        $reading = $iotService->processTelemetry($device, $validated);

        // --- 5. DEQUEUE OLDEST PENDING COMMAND ---
        $pendingCommand = DeviceCommand::where('device_id', $device->id)
            ->where('status', 'queued')
            ->oldest()
            ->first();

        $cmdPayload = null;
        if ($pendingCommand) {
            $pendingCommand->update([
                'status'  => 'sent',
                'sent_at' => now(),
            ]);

            $cmdPayload = [
                'command_id' => $pendingCommand->id,
                'type'       => $pendingCommand->command_type,
                'parameters' => $pendingCommand->parameters,
            ];
        }

        return response()->json([
            'status'          => 'success',
            'device_code'     => $device->device_code,
            'server_time'     => now()->timestamp,
            'reading'         => $reading->toArray(),
            'pending_command' => $cmdPayload,
        ]);
    }

    /**
     * ESP32 Command Execution Acknowledgment.
     */
    public function acknowledgeCommand(Request $request): JsonResponse
    {
        [$device, $authError] = $this->authenticateDevice($request);
        if ($authError) {
            return $authError;
        }

        try {
            $validated = $request->validate([
                'command_id' => ['required', 'integer', 'min:1'],
                'status'     => ['required', 'string', 'in:executed,failed'],
                'details'    => ['nullable', 'string', 'max:500'],
            ]);
        } catch (ValidationException $e) {
            return response()->json([
                'error'   => 'Data acknowledgment tidak valid.',
                'details' => $e->errors(),
            ], 422);
        }

        $command = DeviceCommand::where('device_id', $device->id)->find($validated['command_id']);

        if (! $command) {
            return response()->json(['error' => 'Perintah tidak ditemukan.'], 404);
        }

        $status = $validated['status'];

        $command->update([
            'status'           => $status,
            'acknowledged_at'  => now(),
            'response_payload' => json_encode($request->only(['command_id', 'status', 'details'])),
        ]);

        if ($status === 'executed') {
            if ($command->command_type === 'POWER_ON') {
                $hasRunning = OperationSession::where('device_id', $device->id)
                    ->where('status', 'running')
                    ->exists();
                if (! $hasRunning) {
                    $timerMin = $command->parameters['timer_minutes'] ?? 240;
                    $operatorId = $command->issued_by
                        ?? User::where('neighborhood_id', $device->neighborhood_id)->value('id')
                        ?? $device->configuration?->updated_by
                        ?? User::value('id');

                    if ($operatorId) {
                        OperationSession::create([
                            'session_uuid'            => Str::uuid(),
                            'device_id'               => $device->id,
                            'operator_id'             => $operatorId,
                            'initial_weight'          => $device->current_weight ?? 0,
                            'target_duration_minutes' => $timerMin,
                            'started_at'              => now(),
                            'status'                  => 'running',
                        ]);
                    }
                }
            } elseif (in_array($command->command_type, ['POWER_OFF', 'EMERGENCY_STOP'], true)) {
                $runningSession = OperationSession::where('device_id', $device->id)
                    ->where('status', 'running')
                    ->latest('started_at')
                    ->first();

                if ($runningSession) {
                    $finalWeight = $device->current_weight ?? $runningSession->initial_weight;
                    $isEmergency = $command->command_type === 'EMERGENCY_STOP';
                    $runningSession->finishWithStatus(
                        finalWeight: $finalWeight,
                        status: $isEmergency ? 'emergency_cutoff' : 'stopped_by_user',
                        failureReason: $isEmergency
                            ? 'Dihentikan paksa via EMERGENCY_STOP.'
                            : 'Dihentikan melalui perintah POWER_OFF.',
                    );
                }
            } elseif ($command->command_type === 'SET_TEMP_LIMIT' && $device->configuration) {
                $device->configuration->update([
                    'min_temp_limit' => $command->parameters['min_temp'] ?? $device->configuration->min_temp_limit,
                    'max_temp_limit' => $command->parameters['max_temp'] ?? $device->configuration->max_temp_limit,
                ]);
            } elseif ($command->command_type === 'SET_TIMER' && $device->configuration) {
                if (! empty($command->parameters['timer_minutes'])) {
                    $device->configuration->update([
                        'default_timer_minutes' => (int) $command->parameters['timer_minutes'],
                    ]);
                }
            }
        }

        return response()->json([
            'status'     => 'acknowledged',
            'command_id' => $command->id,
        ]);
    }
}
