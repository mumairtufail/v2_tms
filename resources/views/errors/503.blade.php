@include('errors.layout', [
    'code' => 503,
    'title' => 'Down for maintenance',
    'message' => 'We will be back shortly.',
    'retry' => true,
])
