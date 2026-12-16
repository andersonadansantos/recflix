# Recflix WebView (Android)

Projeto Android reconstruído a partir do `Recflix.aab` original como um aplicativo WebView que abre
`https://recflix.com.br` diretamente.

## Identidade preservada

| Item | Valor |
| --- | --- |
| Package / applicationId | `com.recflix.com.br` |
| Nome exibido | `Recflix` |
| Ícones | PNGs e adaptive icons extraídos do AAB original |
| minSdk / targetSdk / compileSdk | 23 / 36 / 36 |
| versionCode / versionName | 2 / `1.1-webview` |

O AAB original era gerado pelo Kodular e continha apenas DEX/recursos compilados; não havia
código-fonte editável. Por isso a Activity original foi substituída por uma implementação nativa
de WebView. Pacote, nome, ícones e configuração de rede foram mantidos.

## O que a WebView suporta

- JavaScript, DOM Storage, cookies de terceiros (necessário para o Cloudflare Turnstile).
- Navegação interna e botão Voltar do Android (incluindo Android 13+ via `OnBackInvokedCallback`).
- Links externos (`tel:`, `mailto:`, `market:` e sites de outros domínios) abertos fora do app.
- Pop-ups abertos pelo site (`window.open`) em uma janela interna.
- File chooser para formulários e download via `DownloadManager`.
- Vídeo HTML5 em tela cheia (`WebChromeClient.onShowCustomView`).
- Tela de erro amigável com botão “Tentar novamente” quando não há conexão.
- Edge-to-edge/insets e `configChanges` para diferentes tamanhos de tela.

## Assinatura

Foi localizada a keystore original `android.keystore` ao lado do AAB fornecido. Os arquivos finais
foram reassinados com essa keystore (alias `androidkey`), preservando a identidade de assinatura:

`SHA-256: 82:8E:8C:55:B2:79:22:82:07:41:74:8E:EC:97:6D:20:5C:4E:01:85:AD:33:B5:FF:71:9B:7E:48:B4:C3:F3:CC`

O certificado corresponde exatamente ao do `Recflix.aab` original. Nenhuma keystore, senha ou
credencial é versionada; a keystore permanece apenas na pasta local do aplicativo.

## Build local

Requisitos: JDK 17+, Android SDK Platform 36 e Build Tools 36.0.0. O `local.properties` não é
versionado; aponte `sdk.dir` para o SDK instalado. O build release carrega
`https://recflix.com.br`; apenas o build debug aponta para `http://10.0.2.2/recflix` (XAMPP no
emulador), e a política de hosts acompanha a URL configurada. O tráfego HTTP claro é permitido para
as fontes de mídia, como no AAB original.

```powershell
$env:RECFLIX_KEYSTORE_FILE = 'C:\caminho\android.keystore'
$env:RECFLIX_KEYSTORE_PASSWORD = 'senha'
$env:RECFLIX_KEY_ALIAS = 'androidkey'
$env:RECFLIX_KEY_PASSWORD = 'senha'
.\build.ps1
```

Saídas em `android/dist/`:

- `Recflix-1.1-webview.apk` — instalação direta para teste.
- `Recflix-1.1-webview.aab` — envio à Google Play.

## Testes

- `.\gradlew :app:testReleaseUnitTest` executa os testes de política de URL (host próprio vs.
  externo, esquemas bloqueados).
- `bundletool dump manifest --bundle=dist/Recflix-1.1-webview.aab` confirma pacote, permissões,
  SDK e Activity.
- Instale o APK com `adb install -r dist/Recflix-1.1-webview.apk` e valide login, cadastro,
  navegação, reprodução, pop-ups, back e retry sem conexão.
- Validação já executada no emulador Android 36 (1080x2400): login e seleção de perfil no XAMPP
  local, reprodução de um MP4 HTTP, download via `DownloadManager`, `window.open` interno com
  Voltar, resoluções 720x1280/1920x1080/1080x2400 e tela offline com recuperação pelo botão.
