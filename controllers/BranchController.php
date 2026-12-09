<?php
class BranchController
{
    private Branch $branches;

    public function __construct() { $this->branches = new Branch(); }

    public function index(): void
    {
        Auth::require();
        Response::ok($this->branches->all([], '`name` ASC', 200));
    }

    public function show(int $id): void
    {
        Auth::require();
        $b = $this->branches->find($id);
        $b ? Response::ok($b) : Response::error('Branch not found', 404);
    }

    public function store(): void
    {
        Auth::requireAdmin();
        $body = Request::json();
        unset($body['id']);
        $this->validate($body, true);
        try {
            $id = $this->branches->create($body);
            Response::ok($this->branches->find($id), 'Created');
        } catch (PDOException $e) {
            Response::dbError($e, 'Create failed');
        }
    }

    public function update(int $id): void
    {
        Auth::requireAdmin();
        if (!$this->branches->find($id)) Response::error('Branch not found', 404);

        $body = Request::json();
        unset($body['id']);
        $this->validate($body, false);
        try {
            $this->branches->update($id, $body);
            Response::ok($this->branches->find($id), 'Updated');
        } catch (PDOException $e) {
            Response::dbError($e, 'Update failed');
        }
    }

    public function destroy(int $id): void
    {
        Auth::requireAdmin();
        if (!$this->branches->find($id)) Response::error('Branch not found', 404);
        try {
            $this->branches->delete($id);
            Response::ok(null, 'Deleted');
        } catch (PDOException $e) {
            Response::error('Cannot delete branch with related records', 409);
        }
    }

    private function validate(array $b, bool $creating): void
    {
        $errs = [];
        if ($creating) {
            if (!isset($b['code']) || trim((string) $b['code']) === '') $errs['code'] = 'Required';
            if (!isset($b['name']) || trim((string) $b['name']) === '') $errs['name'] = 'Required';
        } else {
            if (array_key_exists('code', $b) && trim((string) $b['code']) === '') $errs['code'] = 'Cannot be empty';
            if (array_key_exists('name', $b) && trim((string) $b['name']) === '') $errs['name'] = 'Cannot be empty';
        }
        if (!empty($b['email']) && filter_var($b['email'], FILTER_VALIDATE_EMAIL) === false) {
            $errs['email'] = 'Invalid email address';
        }
        if ($errs) Response::error('Validation failed', 422, $errs);
    }
}
