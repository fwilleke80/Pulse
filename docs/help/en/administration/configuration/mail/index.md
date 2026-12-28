# Mail

Enable automatic delivery and enter the SMTP connection, credentials, sender and timeout. Test the saved settings using a mailbox you can check.

Batch size limits messages per run. A lease reserves each message during processing. Maximum attempts and retry delays control what happens after a failed send.

Inspect queue status, attempt counts and timestamps. Processing means a worker has claimed the message. Retrying means another attempt is planned. For a terminal failure, correct the cause before retrying manually. A failed send cannot count as delivery.

<!-- chapters -->

## Contents

- [Test SMTP delivery](smtp.md)
