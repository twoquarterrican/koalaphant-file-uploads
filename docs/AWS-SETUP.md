# AWS setup for Gallery Distribution V1

This project uses an existing private S3 bucket. V1 uploads and distributes the original ZIP; it does not inspect or extract archive contents.

## Configured resources

- Bucket: `YOUR_BUCKET_NAME`
- Region: `YOUR_AWS_REGION`
- Gallery prefix: `live/galleries/`
- Default encryption: SSE-S3
- S3 Block Public Access: enabled

## Bucket CORS

The bucket permits multipart part uploads from local WordPress:

```json
[
  {
    "AllowedHeaders": [
      "content-type"
    ],
    "AllowedMethods": [
      "PUT"
    ],
    "AllowedOrigins": [
      "http://localhost:8890"
    ],
    "ExposeHeaders": [
      "ETag"
    ],
    "MaxAgeSeconds": 3600
  }
]
```

Before deploying WordPress, add its exact HTTPS origin to `AllowedOrigins`. Do not replace the origins with `*`.

## IAM object access

The WordPress IAM principal has these permissions under the gallery prefix:

```json
{
  "Version": "2012-10-17",
  "Statement": [
    {
      "Sid": "GalleryZipDistribution",
      "Effect": "Allow",
      "Action": [
        "s3:PutObject",
        "s3:GetObject",
        "s3:AbortMultipartUpload",
        "s3:ListMultipartUploadParts"
      ],
      "Resource": "arn:aws:s3:::YOUR_BUCKET_NAME/live/galleries/*"
    }
  ]
}
```

The application does not need public ACLs, bucket administration, object deletion, or access outside `live/galleries/`.

## Incomplete upload cleanup

The bucket has an enabled lifecycle rule:

- Name: `abort-incomplete-gallery-multipart`
- Prefix: `live/galleries/`
- Action: abort incomplete multipart uploads
- Days after initiation: `1`

This rule removes abandoned multipart parts. It does not expire completed ZIP objects.

## Local credentials

Local bucket, region, prefix, and credentials live in `.local/gallery-uploads-local-secrets.php`. The ignored `.wp-env.override.json` maps that PHP file into local WordPress as a must-use plugin, so wp-env never serializes or prints those values.

Both `.local/` and `.wp-env.override.json` are ignored by Git. The tracked files under `config/` and `.wp-env.override.example.json` document the required shape without containing credentials.

## Verification record

On 2026-07-20:

- Local override JSON parsed successfully.
- Git confirmed `.wp-env.override.json` is ignored.
- AWS STS authenticated the configured credentials.
- `CreateMultipartUpload` succeeded under `live/galleries/setup-check/`.
- `ListParts` succeeded.
- `AbortMultipartUpload` succeeded and removed the disposable upload.
