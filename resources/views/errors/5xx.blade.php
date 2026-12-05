@include('errors.layout', [
    'code' => $exception->getStatusCode(),
    'title' => 'Something went wrong',
    'message' => 'We could not complete that request. Please try again.',
    'retry' => true,
])
