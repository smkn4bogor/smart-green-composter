<?php

namespace App\Http\Controllers\Admin;

use App\Enums\DeviceHealthStatus;
use App\Enums\DeviceStatus;
use App\Http\Controllers\Controller;
use App\Models\AuditLog;
use App\Models\Device;
use App\Models\DeviceCommand;
use App\Models\OperationPermission;
use App\Models\Province;
use App\Models\OperationSession;
use App\Models\Schedule;
use App\Models\SensorReading;
use App\Services\Audit\AuditService;
use App\Services\IoT\DTOs\DeviceCommandDTO;
use App\Services\IoT\IoTService;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Str;
use Illuminate\View\View;

class MonitoringController extends Controller
{
    public function index(Request $request): View
    {
        $user = $request->user();

        // 1. Fetch available devices according to role
        $devicesQuery = Device::query()->with(['city', 'neighborhood.village.district.city.province', 'configuration']);

        if ($user->isAdminKota()) {
            $devicesQuery->where('city_id', $user->city_id);
        } elseif ($user->isAdminRtRw() || $user->isAdminLapangan()) {
            $devicesQuery->where('neighborhood_id', $user->neighborhood_id);
        }

        $devices = $devicesQuery->get();

        // 2. Selected device
        $selectedDeviceId = $request->query('device_id');
        $selectedDevice = null;

        if ($selectedDeviceId) {
            $selectedDevice = $devices->firstWhere('id', (int) $selectedDeviceId);
        } elseif ($devices->count() === 1) {
            // Auto select single device for RT/RW or Lapangan
            $selectedDevice = $devices->first();
        }

        // 3. Check active permission for control
        $hasControlAccess = false;
        $activePermission = null;

        if ($selectedDevice) {
            if ($user->isMasterAdmin() || $user->isAdminRtRw()) {
                // Master admin and RT/RW admin have direct control access
                $hasControlAccess = true;
            } else {
                // Admin Kota and Admin Lapangan require approved unexpired permission
                $activePermission = OperationPermission::where('device_id', $selectedDevice->id)
                    ->where('requester_id', $user->id)
                    ->where('status', 'approved')
                    ->where('expires_at', '>', now())
                    ->latest()
                    ->first();

                $hasControlAccess = (bool) $activePermission;
            }
        }

        // 4. Cascade selector data for Master Admin
        $provinces = $user->isMasterAdmin()
            ? Province::with(['cities.districts.villages.neighborhoods.devices'])->get()
            : collect();

        // 5. Recent commands for selected device
        $recentCommands = $selectedDevice
            ? DeviceCommand::with('issuer')->where('device_id', $selectedDevice->id)->latest()->limit(5)->get()
            : collect();

        // 6. Recent sessions for selected device
        $recentSessions = $selectedDevice
            ? $selectedDevice->operationSessions()->with('operator')->latest('started_at')->limit(4)->get()
            : collect();

        // 7. For Admin Lapangan: Assigned schedules & personal history (Section 5.4)
        $todaySchedules = $user->isAdminLapangan()
            ? Schedule::where('operator_id', $user->id)->whereDate('duty_date', now()->toDateString())->get()
            : collect();

        $myRecentSessions = $user->isAdminLapangan()
            ? $user->operatedSessions()->with('device')->latest('started_at')->limit(5)->get()
            : collect();

        $latestReading = $selectedDevice
            ? SensorReading::where('device_id', $selectedDevice->id)->latest('recorded_at')->first()
            : null;

        return view('admin.monitoring.index', compact(
            'user',
            'devices',
            'selectedDevice',
            'hasControlAccess',
            'activePermission',
            'provinces',
            'recentCommands',
            'recentSessions',
            'todaySchedules',
            'myRecentSessions',
            'latestReading'
        ));
    }

    /**
     * Real-time telemetry JSON endpoint for 5s polling.
     */
    public function telemetry(Request $request, Device $device, IoTService $iotService): JsonResponse
    {
        $user = $request->user();
        if ($user->isAdminKota() && (int) $device->city_id !== (int) $user->city_id) {
            abort(403);
        }
        if (($user->isAdminRtRw() || $user->isAdminLapangan()) && (int) $device->neighborhood_id !== (int) $user->neighborhood_id) {
            abort(403);
        }

        $reading = $iotService->getDeviceStatus($device);
        $device->refresh();

        // Get the latest sensor reading from DB (populated by ESP32 ingest)
        $latestReading = SensorReading::where('device_id', $device->id)
            ->latest('recorded_at')
            ->first();

        $sensorStatus = is_array($latestReading?->sensor_status) ? $latestReading->sensor_status : [];

        return response()->json([
            'device_id'           => $device->id,
            'device_code'         => $device->device_code,
            'status'              => $device->current_status->value,
            'status_label'        => $device->current_status->label(),
            'health_status'       => $device->health_status->value,
            'health_label'        => $device->health_status->label(),
            'connection_status'   => $reading->connectionStatus,
            'is_simulated'        => $reading->isSimulated,
            'temperature'         => number_format($reading->temperature, 1, '.', ''),
            'weight'              => number_format($reading->weight, 2, '.', ''),
            'timer_remaining_sec' => $latestReading?->timer_remaining_sec ?? $reading->timerRemainingSec ?? 0,
            'motor_running'       => $latestReading?->motor_running ?? false,
            'heater_running'      => $latestReading?->heater_running ?? false,
            'sensor_status'       => $sensorStatus,
            'system_state'        => $sensorStatus['system_state'] ?? null,
            'min_temp'            => $reading->minTemperature,
            'max_temp'            => $reading->maxTemperature,
            'last_heartbeat'      => $device->last_heartbeat_at ? $device->last_heartbeat_at->diffForHumans() : 'Belum ada data',
            'last_reading_at'     => $latestReading?->recorded_at?->toIso8601String(),
        ]);
    }

    /**
     * Request control permission (for Admin Kota & Operator Lapangan).
     */
    public function requestPermission(Request $request, Device $device): RedirectResponse
    {
        $user = $request->user();

        $targetDevice = $request->filled('device_id')
            ? Device::findOrFail((int) $request->input('device_id'))
            : $device;

        // Validate regional bounds
        if ($user->isAdminKota() && (int) $targetDevice->city_id !== (int) $user->city_id) {
            abort(403);
        }
        if ($user->isAdminLapangan() && (int) $targetDevice->neighborhood_id !== (int) $user->neighborhood_id) {
            abort(403);
        }

        $validated = $request->validate([
            'action_type' => ['required', 'in:remote_control,run_machine,config_update'],
            'duration_minutes' => ['nullable', 'integer', 'min:15', 'max:480'],
            'custom_duration_minutes' => ['nullable', 'integer', 'min:15', 'max:480'],
            'notes' => ['nullable', 'string', 'max:500'],
        ]);

        $duration = ! empty($validated['custom_duration_minutes'])
            ? (int) $validated['custom_duration_minutes']
            : (int) ($validated['duration_minutes'] ?? 60);

        $permission = OperationPermission::create([
            'device_id' => $targetDevice->id,
            'requester_id' => $user->id,
            'action_type' => $validated['action_type'],
            'duration_minutes_allowed' => $duration,
            'status' => 'pending',
            'requested_at' => now(),
            'notes' => $validated['notes'] ?? null,
        ]);

        AuditService::record(
            action: 'OPERATION_PERMISSION_REQUESTED',
            description: "Pengguna {$user->name} mengajukan izin kendali {$validated['action_type']} ({$duration} menit) untuk perangkat {$targetDevice->device_code}.",
            category: 'ACCESS_CONTROL',
            entityType: 'OperationPermission',
            entityId: $permission->id,
            deviceId: $targetDevice->id,
            approvalId: $permission->id
        );

        return redirect()
            ->route('admin.monitoring.index', ['device_id' => $targetDevice->id])
            ->with('success', "Permintaan izin kendali perangkat {$targetDevice->device_code} ({$duration} menit) telah dikirimkan ke Admin RT/RW.");
    }

    /**
     * Issue command to ESP32 / IoT Service (Queued with strict verification).
     */
    public function sendCommand(Request $request, Device $device, IoTService $iotService): RedirectResponse
    {
        $user = $request->user();

        // Check permission
        $canControl = false;
        if ($user->isMasterAdmin() || $user->isAdminRtRw()) {
            $canControl = true;
        } else {
            $hasActivePerm = OperationPermission::where('device_id', $device->id)
                ->where('requester_id', $user->id)
                ->where('status', 'approved')
                ->where('expires_at', '>', now())
                ->exists();
            $canControl = $hasActivePerm;
        }

        if (! $canControl) {
            return back()->with('error', 'Akses ditolak: Anda belum memiliki izin kendali aktif dari Admin RT/RW.');
        }

        // Blokir pengoperasian jika alat berstatus Rusak (CRITICAL / non-HEALTHY)
        if ($device->health_status !== DeviceHealthStatus::HEALTHY || $device->current_status === DeviceStatus::CRITICAL) {
            if ($request->input('command_type') !== 'EMERGENCY_STOP' && $request->input('command_type') !== 'POWER_OFF') {
                return back()->with('error', "Alat {$device->device_code} berstatus RUSAK dan tidak dapat dioperasikan sampai laporan perbaikan diselesaikan.");
            }
        }

        if ($request->input('command_type') === 'SET_TEMP_LIMIT' && (float) $request->input('max_temp', 65) > 70) {
            return back()->with('error', 'Batas suhu atas tidak boleh melebihi 70°C! Silakan ubah batas suhu maksimal ≤ 70°C.');
        }

        $validated = $request->validate([
            'command_type' => ['required', 'in:POWER_ON,POWER_OFF,SET_TIMER,SET_TEMP_LIMIT,EMERGENCY_STOP'],
            'timer_minutes' => ['nullable', 'integer', 'min:30', 'max:1440'],
            'timer_hours' => ['nullable', 'integer', 'min:1', 'max:24'],
            'min_temp' => ['nullable', 'numeric', 'min:10', 'max:45'],
            'max_temp' => ['nullable', 'numeric', 'min:40', 'max:70'],
        ]);

        $params = [];
        if ($validated['command_type'] === 'POWER_ON') {
            $timerMinutes = $validated['timer_minutes']
                ?? (! empty($validated['timer_hours']) ? (int) $validated['timer_hours'] * 60 : 240);
            $params['timer_minutes'] = $timerMinutes;
            $params['initial_weight'] = $device->current_weight;
        } elseif ($validated['command_type'] === 'SET_TIMER') {
            $timerMinutes = $validated['timer_minutes']
                ?? (! empty($validated['timer_hours']) ? (int) $validated['timer_hours'] * 60 : 240);
            $params['timer_minutes'] = $timerMinutes;
        } elseif ($validated['command_type'] === 'SET_TEMP_LIMIT') {
            $minTemp = (float) ($validated['min_temp'] ?? ($device->configuration->min_temp_limit ?? 20.0));
            $maxTemp = (float) ($validated['max_temp'] ?? ($device->configuration->max_temp_limit ?? 65.0));

            if ($minTemp >= $maxTemp) {
                return back()->with('error', 'Suhu batas bawah harus lebih kecil daripada suhu batas atas.');
            }

            $params['min_temp'] = $minTemp;
            $params['max_temp'] = $maxTemp;
        }

        $cmd = DeviceCommand::create([
            'device_id' => $device->id,
            'command_type' => $validated['command_type'],
            'parameters' => $params,
            'issued_by' => $user->id,
            'status' => 'queued',
        ]);

        AuditService::record(
            action: 'DEVICE_COMMAND_ISSUED',
            description: "Perintah {$validated['command_type']} dikirim ke perangkat {$device->device_code} oleh {$user->name}.",
            category: 'IOT_CONTROL',
            entityType: 'DeviceCommand',
            entityId: $cmd->id,
            deviceId: $device->id,
            commandId: $cmd->id,
            newValues: $params,
            metadata: ['driver' => config('services.iot.driver', 'mock')]
        );

        // Process through IoT Provider
        $cmdDto = new DeviceCommandDTO(
            commandId: $cmd->id,
            deviceId: $device->id,
            command: $validated['command_type'],
            parameters: $params,
            requestedBy: $user->id
        );

        $ack = $iotService->sendCommand($device, $cmdDto);

        if ($ack->status === 'executed' || $ack->status === 'acknowledged') {
            $cmd->update([
                'status' => $ack->status,
                'sent_at' => now(),
                'acknowledged_at' => now(),
                'response_payload' => json_encode($ack->toArray()),
            ]);

            // Auto-create or close OperationSession based on command
            if ($validated['command_type'] === 'POWER_ON') {
                $timerMin = $params['timer_minutes'] ?? 240;
                OperationSession::create([
                    'session_uuid'            => Str::uuid(),
                    'device_id'               => $device->id,
                    'operator_id'             => $user->id,
                    'initial_weight'          => $device->current_weight ?? 0,
                    'target_duration_minutes' => $timerMin,
                    'started_at'              => now(),
                    'status'                  => 'running',
                ]);
            } elseif (in_array($validated['command_type'], ['POWER_OFF', 'EMERGENCY_STOP'])) {
                $runningSession = OperationSession::where('device_id', $device->id)
                    ->where('status', 'running')
                    ->latest('started_at')
                    ->first();

                if ($runningSession) {
                    $finalWeight = $device->current_weight ?? $runningSession->initial_weight;
                    $isEmergency = $validated['command_type'] === 'EMERGENCY_STOP';
                    $runningSession->finishWithStatus(
                        finalWeight: $finalWeight,
                        status: $isEmergency ? 'emergency_cutoff' : 'stopped_by_user',
                        failureReason: $isEmergency
                            ? 'Dihentikan paksa via EMERGENCY_STOP.'
                            : 'Dihentikan melalui perintah POWER_OFF.',
                    );
                }
            }

            $redirect = back()->with('success', "Instruksi {$validated['command_type']} berhasil dieksekusi ({$ack->message}).");
            if ($validated['command_type'] === 'POWER_ON') {
                $redirect->with('power_on_started', $device->device_code);
            }

            return $redirect;
        }

        return back()->with('success', "Instruksi {$validated['command_type']} dimasukkan ke antrean perangkat {$device->device_code}. Menunggu konfirmasi.");
    }
}


