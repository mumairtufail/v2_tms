@include('errors.layout', [
    'code' => 403,
    'title' => 'You don\'t have access to this page',
    'message' => $exception->getMessage() ?: 'Your account is not allowed to open it. Ask your administrator if you need access.',
])
