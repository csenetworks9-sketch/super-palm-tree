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

        $existing = $this->findByNic($parsed['nic']);   // normalised (upper-case) NIC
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

        // Old format: YY DDD NNN C + V or X   (9 digits + letter)
        if (preg_match('/^(\d{2})(\d{3})\d{4}[VX]$/', $nic, $m)) {
            $year   = 1900 + (int) $m[1];
            $days   = (int) $m[2];
            $format = 'old';
        }
        // New format: YYYY DDD NNNN C          (12 digits)
        elseif (preg_match('/^(\d{4})(\d{3})\d{5}$/', $nic, $m)) {
            $year   = (int) $m[1];
            $days   = (int) $m[2];
            $format = 'new';
        } else {
            return null;
        }

        // Day-of-year is 1..366 for men, 501..866 for women.
        $gender = $days > 500 ? 'female' : 'male';
        if ($gender === 'female') $days -= 500;

        if ($days < 1 || $days > 366) return null;

        // NIC day numbers always count February as 29 days. In a non-leap year every
        // day after Feb 28 is therefore one higher than the real day-of-year, and
        // day 60 (a "Feb 29") does not exist.
        $isLeap = ($year % 4 === 0 && $year % 100 !== 0) || $year % 400 === 0;
        if (!$isLeap) {
            if ($days === 60) return null;
            if ($days > 60)   $days -= 1;
        }

        $dob = DateTime::createFromFormat('!Y z', $year . ' ' . ($days - 1));
        if (!$dob || (int) $dob->format('Y') !== $year) return null;

        return [
            'nic'    => $nic,
            'format' => $format,
            'gender' => $gender,
            'dob'    => $dob->format('Y-m-d'),
        ];
    }
}
