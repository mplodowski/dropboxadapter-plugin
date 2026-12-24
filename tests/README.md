# Dropbox Adapter Plugin Tests

## Running Tests

From the plugin directory:

```bash
cd plugins/renatio/dropboxadapter
../../../vendor/bin/pest --configuration=phpunit.xml
```

From the project root:

```bash
vendor/bin/pest plugins/renatio/dropboxadapter/tests -c plugins/renatio/dropboxadapter/phpunit.xml
```

Filter a single group or test:

```bash
../../../vendor/bin/pest --configuration=phpunit.xml --filter=RefreshTokenProvider
```

## Test Structure

### Unit Tests

- **PluginTest** - Settings registered in the system category
- **Classes/ConnectionTesterTest** - Connection check results for valid, rejected and incomplete credentials
- **Classes/HttpClientFactoryTest** - Timeouts of the disk and connection test HTTP clients
- **Classes/RefreshTokenProviderTest** - OAuth2 token exchange, caching and renewal against a mocked Dropbox endpoint
- **Classes/RetryHandlerTest** - Retries of throttled and failed Dropbox requests
- **Models/SettingsTest** - Credential storage, encryption, validation and undecryptable secrets after an APP_KEY change
- **Providers/DropboxServiceProviderTest** - Driver registration, credential validation, auth mode selection, settings fallback and temporary URLs

### Integration Tests

- **ConnectHandlersTest** - Connecting to Dropbox with an access code, and disconnecting
- **PermissionsTest** - Default permission grants per backend role
- **TestConnectionCommandTest** - The `dropbox:test` command
- **TestConnectionHandlerTest** - The settings form's Test connection handler
