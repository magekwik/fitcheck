A 2.4.5-p14 store asking how far it is from 2.4.9 (readiness mode, not in the minimum set in docs/08-testing-release.md).

- smile/elasticsuite 2.10.37 needs magento/framework <103.0.6, so it needs an update (2.12.3 allows 2.4.9).
- fooman/emailattachments-implementation-m2 107.5.2 allows magento/framework ^103.0.0, so it is ready.
- mageplaza/module-core 1.6.2 declares no magento/* requirement, so it is unknown.
- acme/module-erp-sync is from a private repository (written by hand; it is not on Packagist), so it is unknown.
- The stack (PHP 8.1, MariaDB 10.6, OpenSearch 2.19) does not fit 2.4.9.

Source: Magento Open Source 2.4.5-p14 from mirror.mage-os.org; third-party packages from Packagist. Packagist responses are recorded in tests/fixtures/packagist/.
