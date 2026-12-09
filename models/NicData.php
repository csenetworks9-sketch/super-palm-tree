<?php
class NicData extends Model
{
    protected string $table = 'NIC_DATA';
    protected string $primaryKey = 'NIC';
    protected array $fillable = ['NIC', 'format', 'Gender', 'B_Day'];

    /**
     * Insert or update NIC record, deriving DOB/gender/format from the NIC itself.
     */
    public function upsertFromNic(string $nic): array
    {
        $parsed = self::parseNic($nic);
        if (!$parsed) throw new InvalidArgumentException('Invalid NIC number');

        $existing = $this->findByNic($nic);
        if ($existing) return $existing;

        $this->create([
            'NIC'    => $parsed['nic'],
            'format' => $parsed['format'],
            'Gender' => $parsed['gender'],
            'B_Day'  => $parsed['dob'],
        ]);
        return $this->findByNic($parsed['nic']);
    }

    public function findByNic(string $nic): ?array
    {
        $stmt = $this->db->prepare("
            SELECT NIC, format, Gender, B_Day, created_at, updated_at,
                   TIMESTAMPDIFF(YEAR, B_Day, CURDATE()) AS age
            FROM `NIC_DATA` WHERE `NIC` = :n LIMIT 1
        ");
        $stmt->execute([':n' => $nic]);
        return $stmt->fetch() ?: null;
    }

    /**
     * Parse Sri Lankan NIC (old 9-digit + V/X, new 12-digit).
     * Returns null if invalid.
     */
    public static function parseNic(string $nic): ?array
    {
        $nic = strtoupper(trim($nic));

        // Old format: 9 digits + V or X
        if (preg_match('/^(\d{2})(\d{3})(\d{4})[VX]$/', $nic, $m)) {
            $yy   = (int) $m[1];
            $days = (int) ($m[2] . $m[3]);
            $year = 1900 + $yy;
            $format = 'old';
        }
        // New format: 12 digits
        elseif (preg_match('/^(\d{4})(\d{3})(\d{5})$/', $nic, $m)) {
            $year = (int) $m[1];
            $days = (int) ($m[2] . $m[3]);
            $format = 'new';
        } else {
            return null;
        }

        $gender = $days > 500 ? 'female' : 'male';
        if ($gender === 'female') $days -= 500;

        if ($days < 1 || $days > 366) return null;

        $dob = DateTime::createFromFormat('Y z', $year . ' ' . ($days - 1));
        if (!$dob) return null;

        return [
            'nic'    => $nic,
            'format' => $format,
            'gender' => $gender,
            'dob'    => $dob->format('Y-m-d'),
        ];
    }
}
