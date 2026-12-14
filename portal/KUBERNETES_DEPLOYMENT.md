# Kubernetes Deployment

Production: https://grants.apps.nimr.or.tz

- Source: `nimr-tz/gmu`, branch `master`.
- Workflow: `.github/workflows/build-and-deploy.yml`.
- Image: `ghcr.io/nimr-tz/gmu:sha-<full commit SHA>`.
- GitOps: `nimr-tz/platform-gitops`, branch `main`, directory
  `clusters/msmt-02/research/gmu`.
- Argo CD application: `msmt-02-gmu`; Kubernetes namespace: `gmu`.

## Release Checks

Pull requests run the frontend build, Laravel tests, production Composer audit,
npm audit, and a production image build. Merge only after validation passes.
Pushes to `master` publish the immutable image and update the GitOps image pin.
Argo CD then applies the release; workflow success alone does not confirm the
Kubernetes rollout. Check Argo CD health and the deployment image afterwards.

When a dependency audit blocks a release, update affected packages within the
supported version constraints, commit the resulting lockfile, and rerun the
checks. Do not bypass the audit or add advisory exclusions to ship a release.

## Workflow Notifications

GitHub-hosted runners use Gmail SMTP, not the office-only eGA relay. Configure
these GitHub Actions repository secrets:

| Secret | Purpose |
| --- | --- |
| `SMTP_SERVER` | `smtp.gmail.com` |
| `SMTP_PORT` | `465`, with implicit TLS |
| `SMTP_USERNAME` | Approved Gmail sender account |
| `SMTP_PASSWORD` | Gmail app password |
| `GMU_SMTP_TO` | Deployment notification recipient(s) |

The notification job runs after validation, publishing, and GitOps promotion,
including when an earlier job fails. Missing credentials or recipients must
fail the notification job rather than silently report success without sending.
The subject and body include validation, publishing, and promotion results.
Never commit SMTP passwords or print them in workflow logs.

These secrets are separate from runtime application mail settings. In-app
notifications continue to use eGA SMTP from the NIMR network through Kubernetes
configuration; changing workflow secrets does not change application mail.

The production environment also supplies `GMU_GITOPS_SSH_KEY`, the existing
GitOps deploy key. Do not replace it as part of SMTP or dependency maintenance.

## 2026-12-11 Maintenance

The staff dropdown release was blocked by 19 Composer security advisories in
four production packages, not by a frontend build or cluster failure. The
dependency lockfile was updated with a targeted, minimal-change update:

```sh
composer update laravel/framework guzzlehttp/guzzle league/commonmark nesbot/carbon \
  --with-all-dependencies --minimal-changes
composer audit --locked --no-dev
npm audit --audit-level=high
php artisan test
npm run build
```

The existing Gmail configuration was copied from `nimr-tz/rehab` into GMU's
repository secrets, encrypted using GMU's GitHub repository public key. No
plaintext credentials were exported. Existing notification recipients and
application eGA settings were preserved.
