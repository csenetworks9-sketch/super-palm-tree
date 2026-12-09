<?php
class EventController
{
    private Event $events;

    public function __construct() { $this->events = new Event(); }

    public function index(): void
    {
        $user = Auth::require();
        $branchId = ($user['role'] === 'admin')
            ? (isset($_GET['branch_id']) ? (int) $_GET['branch_id'] : null)
            : (int) $user['branch_id'];

        $filters = [
            'status' => $_GET['status'] ?? null,
            'from'   => $_GET['from']   ?? null,
            'to'     => $_GET['to']     ?? null,
        ];
        Response::ok($this->events->listWithCounts($branchId, $filters));
    }

    public function show(int $id): void
    {
        $user = Auth::require();
        $e = $this->events->find($id);
        if (!$e) Response::error('Event not found', 404);

        if ($user['role'] !== 'admin' && (int) $e['branch_id'] !== (int) $user['branch_id']) {
            Response::error('Forbidden', 403);
        }
        Response::ok($e);
    }

    public function store(): void
    {
        $user = Auth::require();
        $body = json_decode(file_get_contents('php://input'), true) ?: [];

        if ($user['role'] !== 'admin') $body['branch_id'] = (int) $user['branch_id'];
        $this->validate($body);

        try {
            $id = $this->events->create($body);
            Response::ok($this->events->find($id), 'Event created');
        } catch (PDOException $e) {
            Response::error('Create failed', 422, $e->errorInfo[2] ?? null);
        }
    }

    public function update(int $id): void
    {
        $user = Auth::require();
        $e = $this->events->find($id);
        if (!$e) Response::error('Event not found', 404);

        if ($user['role'] !== 'admin' && (int) $e['branch_id'] !== (int) $user['branch_id']) {
            Response::error('Forbidden', 403);
        }

        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        $this->events->update($id, $body);
        Response::ok($this->events->find($id), 'Updated');
    }

    public function destroy(int $id): void
    {
        Auth::requireAdmin();
        $this->events->delete($id);
        Response::ok(null, 'Deleted');
    }

    private function validate(array $b): void
    {
        $errs = [];
        if (empty($b['RME_CODE']))   $errs['RME_CODE']   = 'Required';
        if (empty($b['branch_id']))  $errs['branch_id']  = 'Required';
        if (empty($b['event_date'])) $errs['event_date'] = 'Required';
        if ($errs) Response::error('Validation failed', 422, $errs);
    }
}
