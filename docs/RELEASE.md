# Releases do Rastro

Contrato da publicação. O atualizador do plugin (`docs/ATUALIZADOR.md`) só
instala o que segue este formato. Mudou o formato, mude os dois lados no
mesmo PR e suba a versão do formato (`rastro-release-v2`).

## 1. Arquivos de cada versão

Cada versão `vX.Y.Z` (SemVer, sempre maior que a anterior) publica três
arquivos, enviados com a versão ainda em rascunho:

| Arquivo | Conteúdo |
|---|---|
| `rastro-vX.Y.Z.zip` | o plugin, pasta `rastro/` na raiz, montado com `git archive` do commit da tag |
| `rastro-vX.Y.Z.zip.sha256` | uma linha: `<sha256 em hex minúsculo>  rastro-vX.Y.Z.zip` (formato do `sha256sum`) |
| `rastro-vX.Y.Z.zip.sig` | uma linha: assinatura Ed25519 (64 bytes) em hex minúsculo (128 caracteres) da mensagem da seção 2 |

O repositório tem releases imutáveis e tags `v*` protegidas: depois de
publicada, nenhuma versão muda de arquivo nem de commit.

## 2. Mensagem assinada

Texto UTF-8, linhas terminadas em `\n`, nesta ordem:

```
rastro-release-v1
tag: vX.Y.Z
arquivo: rastro-vX.Y.Z.zip
sha256: <sha256 do zip em hex minúsculo>
```

A tag e o nome do arquivo entram na mensagem: uma assinatura válida para
uma versão não serve para outra.

## 3. Chave de assinatura

- Ed25519. Chave privada fora de qualquer repositório e de pasta
  sincronizada com a nuvem (a ferramenta recusa, inclusive por junction ou
  link): `RASTRO_CHAVE_ASSINATURA` ou
  `~/.rastro/chave-assinatura-ed25519.pem` (`node tools/chave.mjs gerar`).
- Com senha: `RASTRO_CHAVE_SENHA` com 16 caracteres ou mais e
  `node tools/chave.mjs proteger` (scrypt N 2^17 deriva a chave de
  AES-256-GCM; arquivo `rastro-chave-v1`). A senha e o token nunca chegam
  aos processos que a release abre (testes, git). A release pede a mesma variável
  para assinar. Guarde a chave e a senha num cofre de senhas, separadas.
- Chaves públicas confiáveis (32 bytes em hex minúsculo):
  `rastro_atualizador_chaves()` em `rastro/atualizacao/chaves.php`. A release recusa assinar com chave que
  não esteja lá.
- Troca de chave: publicar uma versão assinada pela chave antiga que já
  traga a nova em `chaves.php`; na versão seguinte, assinar com a nova e
  tirar a antiga da lista.
- Chave vazada: apagar no GitHub qualquer versão que você não publicou
  (a atualização automática espera 48 h, então há tempo), depois tirar a
  chave da lista numa versão nova assinada com uma chave que continua
  confiável. Se não houver nenhuma, os sites precisam receber o zip novo à
  mão (Plugins, Adicionar, Enviar plugin).
- Chave perdida: gerar outra (`node tools/chave.mjs gerar`), pôr a pública
  no lugar da perdida em `chaves.php` e publicar. Os sites que só confiam
  na perdida recusam essa versão: ela vai uma vez à mão para cada site.
  Foi o caso da 1.2.0 (chave 1 perdida com o computador, chave 2 criada em
  2026-12-04).
- Chave noutro PC: gerar outra com `RASTRO_CHAVE_ASSINATURA` apontando para
  um arquivo novo em `~/.rastro` (nunca sobrescrever nem apagar a antiga),
  pôr a pública ao lado da atual em `chaves.php` e publicar assinando com a
  nova. Quem confere é a versão instalada: sites que só confiam na anterior
  recusam e recebem o zip à mão uma vez. Foi o caso da 1.2.1 (chave 3,
  2026-12-23, `~/.rastro/chave-assinatura-3-ed25519.pem`; a chave 2 segue
  no outro PC e na lista). Liste a tag em `tests/e2e/troca-de-chave.txt`:
  na release, o teste "anterior para a nova" passa a exigir a recusa.

## 4. Como publicar

```bash
node tests/run.js
node tools/release.mjs --dry-run
node tools/release.mjs
```

Antes: subir `Version` e `RASTRO_VERSAO` em `rastro/rastro.php`, o
`Stable tag` de `rastro/readme.txt` e escrever a seção `## [X.Y.Z]` do
`CHANGELOG.md`, num commit próprio já na `main`.

A ferramenta para em qualquer falha antes de publicar: branch diferente da
`main`, mudança local, HEAD diferente de `origin/main`, tag já usada,
versões diferentes entre os arquivos (ou fora do formato que o plugin
aceita), suíte vermelha, `export-ignore`/`export-subst` no
`.gitattributes`, link simbólico, lista do zip gerado diferente da árvore,
arquivo de desenvolvimento no zip, zip acima de 5 MB, chave fora da lista.
Depois de enviar, confere nome, tamanho e SHA-256 de cada arquivo no
rascunho (pelo `digest` da API ou baixando o arquivo) e só então publica
como a versão mais recente. Por fim baixa a versão publicada como um site
baixaria, sem token, e confere SHA-256 e assinatura (até 3 tentativas);
se falhar, avisa. Os sites recusam pacote que não confere; com versões
imutáveis, a saída é apagar a versão (a tag fica reservada) e publicar uma
versão maior.

Token: `GITHUB_TOKEN`, `GH_TOKEN` ou o do Git (`git credential fill`), com
escrita em Contents. Nunca é impresso nem gravado.
