@include('errors.layout', [
    'code' => 500,
    'title' => 'Something went wrong',
    'message' => 'We could not complete that request. Please try again.',
    'retry' => true,
])
