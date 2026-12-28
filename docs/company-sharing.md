# Company access for a single drive

## Placement office

1. Open a published or closed drive and choose **Share with company**. Verify the recipient with your existing company contact. A one-time code confirms control of a mailbox, so selecting the right address matters.
2. Enter one address. Leave **Include résumés** off for a list-only invitation. Click **Email secure link**. Give each HR contact their own invitation.
3. For résumé screening before shortlisting, use **Review résumés for early access** on the same page. Check the exact file, including links and metadata. Clear it only if it has no phone number or personal email. Clearance is manual, applies to that application and file version across résumé-enabled invitations for this drive, and can be removed. TPMS does not redact or rewrite PDFs.
4. HR returns application IDs through the agreed channel. Use the existing bulk stage change in **Applications**. External guests cannot modify applications or create jobs.
5. **Disable link** stops new access and downloads even in a verified session. Check **Access history** for the invited address, link number, timestamps, views and download requests. Audit entries document requests, not proof of receipt. Stored copies cannot be recalled.

## What HR receives

Opening the email link only displays a verification screen. Request a six-digit code, then enter it in the same browser within ten minutes. Each new code replaces the previous one. Five failed attempts invalidate the code. There is a one-minute resend delay and additional IP throttling. The verified browser can use that invitation for 30 minutes, up to its 14-day expiry. Use **End access** on a shared device.

The live list and CSV include the application ID, student name, department, graduating class, verified CGPA at application and stage. Phone and personal email fields are withheld until a permitted shortlisted or later stage. The CSV contains no file links. Downloads of approved primary résumés are checked separately.

The system excludes applications without recorded sharing consent for the same company, withdrawn and rejected applications, and inactive student accounts. It stops serving inactive companies or cancelled drives. Version 2 of the application declaration records the selected résumé UUID. For version 1 consent, only an approved primary résumé reviewed no later than the application time qualifies. Replacements do not inherit early clearance.

## Deployment

- Apply the drive shares migration with `php artisan migrate`. Keep the existing recruiter account workflow available.
- Set `APP_URL` to the trusted public HTTPS origin. Enforce HTTPS and secure session cookies, set `APP_DEBUG=false`, and use a shared server-side session store and shared rate-limit cache on multi-server installations.
- Configure a delivery mailer such as SMTP and a valid sender. Invitations and codes send synchronously. The log and array mailers are disabled outside tests for this flow. A failed invitation is disabled automatically.
- Exclude `/company/*` from caching, analytics and request-body capture. Redact invitation paths and email contents in reverse proxy and delivery logs. Protect the mail and audit systems as student-data infrastructure.
- Use a dedicated empty PostgreSQL test database for `php artisan test --filter=DriveShareTest`. The tests fake email delivery. Verify the mail transport with an internal test mailbox and synthetic drive before production use.

## Résumé downloads

On the TPO invitation form, check **Include résumés** to enable company downloads. The form shows how many applicants currently have a permitted résumé. List-only invitations stay list-only. If a recipient needs different permissions, disable their old link and send a new invitation.

The company page offers a single download beside each eligible applicant and ZIP downloads across the entire drive in groups of up to 25. Match `applicant-123.pdf` to application ID 123 in the CSV. No original filenames, internal storage paths or résumé URLs are included. Each download rechecks file size and SHA-256 against the approved document and rechecks access after preparing the file. If an application is withdrawn, a review changes or a link is disabled, refresh the list before trying again. A ZIP request fails as a whole if any file no longer qualifies. Access history records the mailbox, application IDs and document IDs.

Enable PHP's ZIP extension for bulk downloads. Without it, individual downloads still work. Use a private, writable OS temporary directory with space for the inputs and archive (about 250 MiB per concurrent batch at the default 5 MiB limit). No generated archives are saved to public storage.
