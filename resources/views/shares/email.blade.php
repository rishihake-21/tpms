{{ config('app.name') }} · Training and Placement Office

@if($code)
Your one-time access code is {{ $code }}.

Enter it in the same browser that requested it within 10 minutes. Do not forward this code. If you did not request it, ignore this email.
@else
You have been invited to review applicants for one campus drive. Open the link below and request a code at this mailbox. No account is required.

{{ $link }}

The invitation expires in 14 days and can be withdrawn sooner. Please keep the link and files private, use them only for recruitment and return shortlisted application IDs directly to the placement office.
@endif
