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
        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        $this->validate($body);
        try {
            $id = $this->branches->create($body);
            Response::ok($this->branches->find($id), 'Created');
        } catch (PDOException $e) {
            Response::error('Create failed', 422, $e->errorInfo[2] ?? null);
        }
    }

    public function update(int $id): void
    {
        Auth::requireAdmin();
        $body = json_decode(file_get_contents('php://input'), true) ?: [];
        $this->branches->update($id, $body);
        Response::ok($this->branches->find($id), 'Updated');
    }

    public function destroy(int $id): void
    {
        Auth::requireAdmin();
        try {
            $this->branches->delete($id);
            Response::ok(null, 'Deleted');
        } catch (PDOException $e) {
            Response::error('Cannot delete branch with related records', 409);
        }
    }

    private function validate(array $b): void
    {
        $errs = [];
        if (empty($b['code'])) $errs['code'] = 'Required';
        if (empty($b['name'])) $errs['name'] = 'Required';
        if ($errs) Response::error('Validation failed', 422, $errs);
    }
}
