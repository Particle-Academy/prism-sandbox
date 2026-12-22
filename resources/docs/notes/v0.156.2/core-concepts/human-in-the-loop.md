Your application must store and correlate the approval decisions and the pending call's arguments. After the resume, store the messages it returned, which hold the call's result, before you send the next request.

```php
use Prism\Prism\ValueObjects\Messages\ToolResultMessage;
use Prism\Prism\ValueObjects\ToolApprovalResponse;

$decisions = new ToolResultMessage([], [
    new ToolApprovalResponse($request->approvalId, approved: true),
    // or: new ToolApprovalResponse($id, approved: false, reason: 'Too risky'),
]);

$final = Prism::text()
    ->using('anthropic', 'claude-sonnet-5-5')
    ->withTools([$deleteTool])
    ->withMessages([...$response->messages, $decisions])
    ->asText();

// Persist $history before you send the next request.
$history = $final->messages->all();
```

A structured response has no `messages` list. Resume it from the last step,
whose messages end with the assistant's tool calls and their approval requests:

```php
$step = $response->steps->last();

$final = Prism::structured()
    ->using('anthropic', 'claude-sonnet-5-5')
    ->withSchema($schema)
    ->withTools([$deleteTool])
    ->withMessages([...$step->messages, $decisions])
    ->asStructured();

// Persist $history before you send the next request.
$history = $final->steps->last()->messages;
```

This note covers whole and structured replies.
