<?php
class EventController
{
    private Event $events;

    public function __construct() { $this->events = new Event(); }

    public function index(): void
    {
        $user = Auth::require();
        $branchId = ($user['role'] === 'admin')
            ? Request::intQuery('branch_id')
            : (int) $user['branch_id'];

        $filters = [
            'status' => Request::strQuery('status'),
            'from'   => $this->validDateOrNull(Request::strQuery('from')),
            'to'     => $this->validDateOrNull(Request::strQuery('to')),
        ];
        Response::ok($this->events->listWithCounts($branchId, $filters));
    }

    public function show(int $id): void
    {
        $user = Auth::require();
        $e = $this->authorizedEvent($id, $user);
        Response::ok($e);
    }

    public function store(): void
    {
        $user = Auth::require();
        $body = Request::json();
        $body = $this->normalise($body);

        // Branch staff can only create events for their own branch.
        if ($user['role'] !== 'admin') $body['branch_id'] = (int) $user['branch_id'];
        $this->validate($body, true);

        try {
            $id = $this->events->create($body);
            Response::ok($this->events->find($id), 'Event created');
        } catch (PDOException $e) {
            Response::dbError($e, 'Create failed');
        }
    }

    public function update(int $id): void
    {
        $user = Auth::require();
        $this->authorizedEvent($id, $user);

        $body = Request::json();
        $body = $this->normalise($body);

        // Only admins may move an event to another branch.
        if ($user['role'] !== 'admin') unset($body['branch_id']);
        $this->validate($body, false);

        try {
            $this->events->update($id, $body);
            Response::ok($this->events->find($id), 'Updated');
        } catch (PDOException $e) {
            Response::dbError($e, 'Update failed');
        }
    }

    public function destroy(int $id): void
    {
        Auth::requireAdmin();
        if (!$this->events->find($id)) Response::error('Event not found', 404);

        try {
            $this->events->delete($id);
            Response::ok(null, 'Deleted');
        } catch (PDOException $e) {
            // Events that already have participants are protected by a foreign key.
            if ((int) ($e->errorInfo[1] ?? 0) === 1451) {
                Response::error('Cannot delete an event that has participants. Cancel it instead.', 409);
            }
            Response::dbError($e, 'Delete failed');
        }
    }

    // ---------- helpers ----------

    /** Load an event and make sure this user may access it (own branch, or admin). */
    private function authorizedEvent(int $id, array $user): array
    {
        $e = $this->events->find($id);
        if (!$e) Response::error('Event not found', 404);

        if ($user['role'] !== 'admin' && (int) $e['branch_id'] !== (int) $user['branch_id']) {
            Response::error('Forbidden', 403);
        }
        return $e;
    }

    /** Drop the id and treat blank numeric fields as "not sent" so the column default applies. */
    private function normalise(array $b): array
    {
        unset($b['id']);
        foreach (['cost', 'participants'] as $k) {
            if (array_key_exists($k, $b) && is_string($b[$k]) && trim($b[$k]) === '') unset($b[$k]);
        }
        return $b;
    }

    private function validDateOrNull(?string $d): ?string
    {
        return ($d !== null && $this->isDate($d)) ? $d : null;
    }

    private function isDate(string $d): bool
    {
        $dt = DateTime::createFromFormat('!Y-m-d', $d);
        return $dt && $dt->format('Y-m-d') === $d;
    }

    /**
     * @param bool $creating  true: required fields must be present; false: only check fields that were sent
     */
    private function validate(array $b, bool $creating): void
    {
        $errs = [];

        if ($creating) {
            if (!isset($b['RME_CODE']) || trim((string) $b['RME_CODE']) === '') $errs['RME_CODE']   = 'Required';
            if (empty($b['branch_id']))                                         $errs['branch_id']  = 'Required';
            if (empty($b['event_date']))                                        $errs['event_date'] = 'Required';
        } else {
            if (array_key_exists('RME_CODE', $b) && trim((string) $b['RME_CODE']) === '') $errs['RME_CODE'] = 'Cannot be empty';
            if (array_key_exists('event_date', $b) && empty($b['event_date']))            $errs['event_date'] = 'Cannot be empty';
        }

        if (!empty($b['event_date']) && !$this->isDate((string) $b['event_date'])) {
            $errs['event_date'] = 'Use format YYYY-MM-DD';
        }
        if (isset($b['branch_id']) && $b['branch_id'] !== '' && filter_var($b['branch_id'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) === false) {
            $errs['branch_id'] = 'Must be a valid branch id';
        }
        if (isset($b['cost']) && $b['cost'] !== '' && (!is_numeric($b['cost']) || (float) $b['cost'] < 0)) {
            $errs['cost'] = 'Must be a number, 0 or more';
        }
        if (isset($b['participants']) && $b['participants'] !== '' && filter_var($b['participants'], FILTER_VALIDATE_INT, ['options' => ['min_range' => 0]]) === false) {
            $errs['participants'] = 'Must be a whole number, 0 or more';
        }

        if ($errs) Response::error('Validation failed', 422, $errs);
    }
}
