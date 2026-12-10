<?php

namespace App\Traits;

use App\Models\AuditTrail;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Request;

trait Auditable
{
    /**
     * Boot the auditable trait
     */
    protected static function bootAuditable()
    {
        static::created(function ($model) {
            $model->auditLog('created', null, $model->getAttributes());
        });

        static::updated(function ($model) {
            $model->auditLog('updated', $model->getOriginal(), $model->getChanges());
        });

        static::deleted(function ($model) {
            $model->auditLog('deleted', $model->getOriginal(), null);
        });
    }

    /**
     * Log audit trail
     */
    public function auditLog($action, $oldValues = null, $newValues = null, $description = null)
    {
        $user = Auth::user();
        $oldValues = $this->sanitizeAuditValues($oldValues);
        $newValues = $this->sanitizeAuditValues($newValues);

        AuditTrail::create([
            'user_type' => $user ? get_class($user) : null,
            'user_id' => $user ? $user->id : null,
            'event' => $action,
            'auditable_type' => get_class($this),
            'auditable_id' => $this->getKey(),
            'old_values' => $oldValues,
            'new_values' => $newValues,
            'url' => Request::fullUrl(),
            'ip_address' => Request::ip(),
            'user_agent' => Request::userAgent(),
            'tags' => $description ?: $this->getAuditDescription($action),
        ]);
    }

    /**
     * Strip sensitive attributes and redact nested secrets before persisting audit trails.
     */
    protected function sanitizeAuditValues(?array $values): ?array
    {
        if ($values === null) {
            return null;
        }

        $excluded = array_unique(array_merge(
            [
                'password',
                'remember_token',
                'pppoe_password',
                'snmp_community',
                'write_snmp_community',
                'api_key',
                'api_secret',
                'secret',
                'token',
            ],
            method_exists($this, 'getHidden') ? $this->getHidden() : [],
            property_exists($this, 'auditExclude') && is_array($this->auditExclude) ? $this->auditExclude : []
        ));

        foreach ($excluded as $key) {
            unset($values[$key]);
        }

        return $this->redactNestedSecrets($values);
    }

    /**
     * Recursively redact nested secret keys inside JSON/array payloads such as wifi_config.
     */
    protected function redactNestedSecrets(array $data): array
    {
        $secretKeys = ['password', 'pppoe_password', 'secret', 'token', 'api_key', 'snmp_community'];

        foreach ($data as $k => $v) {
            if (is_string($v)) {
                $decoded = json_decode($v, true);
                if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                    $data[$k] = $this->redactNestedSecrets($decoded);
                    continue;
                }
            }

            if (is_string($k) && in_array(strtolower($k), $secretKeys, true)) {
                $data[$k] = '[REDACTED]';
            } elseif (is_array($v)) {
                $data[$k] = $this->redactNestedSecrets($v);
            }
        }

        return $data;
    }

    /**
     * Get audit description
     */
    protected function getAuditDescription($action)
    {
        $modelName = class_basename($this);
        
        switch ($action) {
            case 'created':
                return "Created new {$modelName} record";
            case 'updated':
                return "Updated {$modelName} record";
            case 'deleted':
                return "Deleted {$modelName} record";
            default:
                return "Performed {$action} on {$modelName} record";
        }
    }

    /**
     * Get audit trails for this model
     */
    public function auditTrails()
    {
        return $this->hasMany(AuditTrail::class, 'record_id')
                    ->where('table_name', $this->getTable())
                    ->orderBy('created_at', 'desc');
    }
}
