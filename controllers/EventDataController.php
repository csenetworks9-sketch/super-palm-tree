<?php
class EventDataController
{
    /** Fields a client may send when adding/editing a participant. */
    private const TEXT_FIELDS = [
        'TITLE', 'CLIENT_NAME', 'SURNAME', 'OCCUPATION', 'PHONE_NO',
        'ADDRESS1', 'ADDRESS2', 'ADDRESS3', 'TOWN', 'COUNTRY', 'EMAIL',
    ];

    private EventData $data;
    private Event $events;

    public function __construct()
    {
        $this->data   = new EventData();
        $this->events = new Event();
    }

    public function indexByEvent(int $eventId): void
    {
        $user = Auth::require();
        $this->authorizedEvent($eventId, $user);

        $includeRemoved = isset($_GET['include_removed']) && $_GET['include_removed'] === '1';
        Response::ok($this->data->listByEvent($eventId, $includeRemoved));
    }

    public function indexByCustomer(string $nic): void
    {
        $user = Auth::require();

        $parsed = NicData::parseNic($nic);
        if (!$parsed) Response::error('Invalid NIC', 422, ['NIC' => 'Invalid format']);

        // Branch staff only see this customer's history within their own branch.
        $branchId = ($user['role'] === 'admin') ? null : (int) $user['branch_id'];
        Response::ok($this->data->listByCustomer($parsed['nic'], $branchId));
    }

    public function store(int $eventId): void
    {
        $user = Auth::require();
        $this->authorizedEvent($eventId, $user);

        $body = $this->clean(Request::json());

        $errs = $this->validate($body, true);
        if ($errs) Response::error('Validation failed', 422, $errs);

        if (!empty($body['NIC'])) {
            $parsed = NicData::parseNic((string) $body['NIC']);
            if (!$parsed) Response::error('Invalid NIC', 422, ['NIC' => 'Invalid format']);
            $body['NIC'] = $parsed['nic'];
        } else {
            unset($body['NIC']);
        }

        try {
            $id = $this->data->registerParticipant($eventId, $body);
            Response::ok($this->data->find($id), 'Participant added');
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                Response::error('This NIC is already registered for this event', 409);
            }
            Response::dbError($e, 'Failed');
        }
    }

    public function update(int $id): void
    {
        $user = Auth::require();
        $this->authorizedParticipant($id, $user);

        $body = $this->clean(Request::json());

        $errs = $this->validate($body, false);
        if ($errs) Response::error('Validation failed', 422, $errs);

        if (array_key_exists('NIC', $body)) {
            if ($body['NIC'] === null || trim((string) $body['NIC']) === '') {
                $body['NIC'] = null;                              // clear the NIC
            } else {
                $parsed = NicData::parseNic((string) $body['NIC']);
                if (!$parsed) Response::error('Invalid NIC', 422, ['NIC' => 'Invalid format']);
                $body['NIC'] = $parsed['nic'];
            }
        }

        try {
            $this->data->updateParticipant($id, $body);
            Response::ok($this->data->find($id), 'Updated');
        } catch (PDOException $e) {
            if ((int) ($e->errorInfo[1] ?? 0) === 1062) {
                Response::error('This NIC is already registered for this event', 409);
            }
            Response::dbError($e, 'Update failed');
        }
    }

    public function destroy(int $id): void
    {
        $user = Auth::require();
        $this->authorizedParticipant($id, $user);
        $this->data->softRemove($id);
        Response::ok(null, 'Marked as removed');
    }

    public function restore(int $id): void
    {
        $user = Auth::require();
        $this->authorizedParticipant($id, $user);
        $this->data->restore($id);
        Response::ok(null, 'Restored');
    }

    // ---------- helpers ----------

    /** Load an event and make sure this user may access it (own branch, or admin). */
    private function authorizedEvent(int $eventId, array $user): array
    {
        $event = $this->events->find($eventId);
        if (!$event) Response::error('Event not found', 404);

        if ($user['role'] !== 'admin' && (int) $event['branch_id'] !== (int) $user['branch_id']) {
            Response::error('Forbidden', 403);
        }
        return $event;
    }

    /** Load a participant and make sure the event it belongs to is one this user may access. */
    private function authorizedParticipant(int $id, array $user): array
    {
        $row = $this->data->find($id);
        if (!$row) Response::error('Participant not found', 404);

        $this->authorizedEvent((int) $row['event_id'], $user);
        return $row;
    }

    /**
     * Keep only the fields a client is allowed to set. event_id comes from the URL,
     * status is changed only through the remove/restore endpoints.
     */
    private function clean(array $body): array
    {
        $out = [];
        foreach (self::TEXT_FIELDS as $f) {
            if (array_key_exists($f, $body)) {
                $out[$f] = is_string($body[$f]) ? trim($body[$f]) : $body[$f];
            }
        }
        if (array_key_exists('NIC', $body)) {
            $out['NIC'] = is_string($body['NIC']) ? trim($body['NIC']) : $body['NIC'];
        }
        return $out;
    }

    private function validate(array $b, bool $creating): array
    {
        $errs = [];

        if ($creating) {
            if (!isset($b['CLIENT_NAME']) || $b['CLIENT_NAME'] === '') $errs['CLIENT_NAME'] = 'Required';
        } elseif (array_key_exists('CLIENT_NAME', $b) && $b['CLIENT_NAME'] === '') {
            $errs['CLIENT_NAME'] = 'Cannot be empty';
        }

        if (!empty($b['EMAIL']) && filter_var($b['EMAIL'], FILTER_VALIDATE_EMAIL) === false) {
            $errs['EMAIL'] = 'Invalid email address';
        }

        return $errs;
    }
}
