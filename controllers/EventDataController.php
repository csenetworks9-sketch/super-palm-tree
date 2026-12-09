<?php
class EventDataController
{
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
        $event = $this->events->find($eventId);
        if (!$event) Response::error('Event not found', 404);

        if ($user['role'] !== 'admin' && (int) $event['branch_id'] !== (int) $user['branch_id']) {
            Response::error('Forbidden', 403);
        }

        $includeRemoved = isset($_GET['include_removed']) && $_GET['include_removed'] === '1';
        Response::ok($this->data->listByEvent($eventId, $includeRemoved));
    }

    public function indexByCustomer(string $nic): void
    {
        Auth::require();
        Response::ok($this->data->listByCustomer($nic));
    }

    public function store(int $eventId): void
    {
        $user = Auth::require();
        $event = $this->events->find($eventId);
        if (!$event) Response::error('Event not found', 404);

        if ($user['role'] !== 'admin' && (int) $event['branch_id'] !== (int) $user['branch_id']) {
            Response::error('Forbidden', 403);
        }

        $body = json_decode(file_get_contents('php://input'), true) ?: [];

        if (empty($body['CLIENT_NAME'])) {
            Response::error('Validation failed', 422, ['CLIENT_NAME' => 'Required']);
        }

        if (!empty($body['NIC'])) {
            $parsed = NicData::parseNic($body['NIC']);
            if (!$parsed) Response::error('Invalid NIC', 422, ['NIC' => 'Invalid format']);
            $body['NIC'] = $parsed['nic'];
        } else {
            unset($body['NIC']);
        }

        try {
            $id = $this->data->registerParticipant($eventId, $body);
            Response::ok($this->data->find($id), 'Participant added');
        } catch (PDOException $e) {
            if (($e->errorInfo[1] ?? 0) === 1062) {
                Response::error('This NIC is already registered for this event', 409);
            }
            Response::error('Failed', 422, $e->errorInfo[2] ?? null);
        }
    }

    public function update(int $id): void
    {
        Auth::require();
        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        $this->data->update($id, $body);
        Response::ok($this->data->find($id), 'Updated');
    }

    public function destroy(int $id): void
    {
        Auth::require();
        $this->data->softRemove($id);
        Response::ok(null, 'Marked as removed');
    }

    public function restore(int $id): void
    {
        Auth::require();
        $this->data->restore($id);
        Response::ok(null, 'Restored');
    }
}
