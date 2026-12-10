Painel de dados do portal para administradores, com gráficos, tabelas filtráveis e download de qualquer recorte em XLSX ou CSV.

== Descrição ==

O CEdu WP Analytics reúne num só painel os números do portal. Cada tela tem indicadores, gráficos com a tabela de dados ao lado e listas com filtros, ordenação e o botão "Exportar", que gera o recorte visível em XLSX (com aba de metadados) ou CSV.

Telas: Início (números e alertas), Usuários, Acervo, Campanhas, Instituições, Conteúdo (publicações e comentários), Mídia e downloads, Formulários, Segurança, Buscas e acessos (buscas, 404, redirecionamentos, Google Analytics 4 e Search Console), Relatórios, Plataforma (plugins, tema e ambiente) e Sobre. Acervo, Campanhas e Instituições vêm do perfil do Cemaden Educação (`includes/perfis/cemaden/`); o núcleo é genérico.

* Visível só para quem tem a capacidade `manage_options`, nas telas e na API.
* Só lê os dados do site. Exceções: a data do último login (meta de usuário própria) e o encurtamento dos IPs antigos do Download Monitor, que só roda quando um administrador clica e confirma.
* Nomes e e-mails aparecem nas tabelas; CPF, gênero, raça/cor, telefone, IP e navegador nunca aparecem na tela.
* Exportação em lotes, sem arquivos no disco: as partes ficam no banco por até duas horas. Proteção contra fórmulas em CSV.
* Registro de exportações (quem, quando, lista, filtros, colunas, linhas, anonimizada ou não) e relatórios salvos, compartilhados entre os administradores.
* Exportação anonimizada: remove as colunas pessoais e troca identificadores por códigos estáveis.
* Integração com as ferramentas de privacidade do WordPress (exportar e apagar dados pessoais).
* Sem CDN e sem Composer: as bibliotecas vêm dentro do plugin.


= Serviços externos =

Uma vez por dia (e quando o administrador clica em "Consultar o wordpress.org agora"), o plugin consulta a API pública do diretório de plugins do WordPress.org (https://api.wordpress.org/plugins/info/1.2/) para saber a data da última versão de cada plugin instalado. É enviado apenas o slug de cada plugin. Plugins que declaram outro servidor de atualização (cabeçalho Update URI) não são consultados. Termos: https://wordpress.org/about/privacy/

Duas vezes por dia, junto com a verificação de atualizações do WordPress, o plugin consulta a lista de tags do repositório na API do GitHub (https://api.github.com/repos/alxmqsjr/cedu-wp-analytics/tags) para saber se há versão nova. Ao abrir "Ver detalhes", lê o readme.txt da versão em https://raw.githubusercontent.com; ao atualizar, baixa o pacote de https://github.com. Não são enviados dados do site. Termos: https://docs.github.com/site-policy/privacy-policies/github-general-privacy-statement

Se o administrador configurar uma conta de serviço do Google (constantes no `wp-config.php`), o plugin consulta uma vez por dia a Google Analytics Data API (https://analyticsdata.googleapis.com) e a Search Console API (https://www.googleapis.com/webmasters/v3/), e pede o token de acesso a https://oauth2.googleapis.com. São enviados só o id da propriedade, o endereço do site e o período; os dados voltam agregados por dia. Sem essas constantes, nada é enviado ao Google. Termos: https://policies.google.com/privacy
