// マークダウンの基本設定
const markdown_setting = window.markdownit({
  html: true, // htmlタグを有効にする
  breaks: true, // md内の改行を<br>に変換 例) AAA → <p>AAA<br></p>
});

// 只…定義しているだけ！render();するタイミングで、実行される
markdown_setting.core.ruler.push('my_plugin', (state) => {
  const tokenList = state.tokens;
  
  for (let i = 0; i < tokenList.length; i++) {
    /*
    @n fence＝(黒背景)(インデント無)
    @n * AAA と書いてもレンダーしない！自前置換を入れる
    @n 参考)
    @n fence・code_block(未確認)・html_block・inline(未確認)
    */
    if (tokenList[i].type === 'fence') { // 該当例)```\nAAA\nAAA\n```\n
//console.log(tokenList[i].content);
//console.log("fence mae[" + tokenList[i].content + "]");

      // コードブロック内のHTML
///   tokenList[i].content = tokenList[i].content.replace(/&lt; (\/|)(.+?)&gt;/g, '&lt;$1$2&gt;'); // '<br>AAA'は無置換！'<<<'は'&lt;&lt;&lt;'…'< br>AAA'は'&lt; br&gt;AAA'
    }
  }
});

/*
@n カスタムブロック専用レンダラー
@n ::: は、markdown-it-container
@n ;;; は、自分
*/
let agent3sNum = 0;
markdown_setting.renderer.rules.custom_block_open = function(tokens, idx) {
  const token = tokens[idx];
  const classAttr = token.attrs ? token.attrs.find(([name]) => name === 'class')?.[1] : ''; // 戻り値：''
  let   titleAttr = token.attrs ? token.attrs.find(([name]) => name === 'title')?.[1] : ''; // 戻り値：''
 if (classAttr === 'bden') {
  const den = titleAttr.match(/^([0-9]{4}|mylist):?$/i)?.[1];
  const arg = den ? `${den}:` : "5002:";
 if (den?.toLowerCase() !== 'mylist') {
  agent3s(arg, agent3sNum);
  return `<div style="caret-color:transparent; display:flex; flex-direction:column;"><div id="agentsts${agent3sNum}"></div>${lineType}<span id="spekksts${agent3sNum}" style="font-family: Arial, sans-serif; font-size:12px; color:#666666; letter-spacing:1px;"></span>`;
 } else { let data = null;

    $.ajax({
        url: "https://www.bden.net/mylist.php",
        type: "POST",
        contentType: "application/json",
        data: JSON.stringify({}),
        dataType: "json",
        async: false,
        success: function(response) {
            data = response;
        },
        error: function(xhr, status, error) {
            console.error(error);
        }
    });

    let html = "";
    let number = 10000;

 if(data){
    html = `<TABLE id="dummy" border="0" cellpadding="0" cellspacing="0" style="border-collapse:collapse; caret-color:transparent;">`;
    data.users.forEach(user => {
if(user.profile !== null){
        html += `<TR>`;
        html += `<TD style="border: 1px dashed black;"><div id="agentsts${number}"></div><div id="iam${number}" hidden>9999</div></TD>`;
        html += `<TD style="border: 1px dashed black;">
<TABLE id="dummy" style="width:80px; height:80px; border-collapse:collapse; table-layout:fixed;">
<TR><TD style="border-bottom:1px dashed black; padding:2px 5px; line-height:normal; height:1%;" class="sipuriT">${user.sipuri}</TD></TR>
<TR><TD style="border-bottom:1px dashed black; padding:2px 3px; line-height:normal; height:1%; white-space:nowrap;" class="nicknameT">${user.nickname || '　'}</TD></TR>
<TR><TD style="padding-left:5px; line-height:normal;" class="spekT"><div id="spekksts${number}"></div></TD></TR></TABLE></TD>`;
        html += `<TD style="border: 1px dashed black;"><img src="https://www.bden.net/images/80x80/${user.picture}.png"></TD>`;
        html += `<TD style="border: 1px dashed black; width:500px; text-align:left; vertical-align:top;" class="profileT">${user.profile}</TD>`;
        html += `</TR>`;
        agent3s(`${user.sipuri}:`, number);
}
        number++;
    });
    html += `</TABLE>`;
 }
    return html;
 }

 } else {
  // --- アイコンを常に表示 ---
  let iconHtml = '';
  if ((classAttr === 'note') || (classAttr === 'info')) {
    iconHtml = '<i class="fa fa-check-circle"></i> ';
  } else if (classAttr === 'warning') {
    iconHtml = '<i class="fa fa-exclamation-circle"></i> ';
  } else if (classAttr === 'alert') {
    iconHtml = '<i class="fa fa-times-circle"></i> ';  // alert の赤いアイコン
  }
  // タイトルがあれば表示、タイトルがない場合でもアイコンを表示
  let result = '';
  if (titleAttr) {
/// titleAttr = titleAttr.replace(/`([^`\n]+)`/g, "<code>$1</code>"); // :::内のタイトル
/// titleAttr = titleAttr.replace(/\*\*([^\n\*]+)\*\*/g, "<strong>$1</strong>");
/// titleAttr = titleAttr.replace(/~~([^~\n]+)~~/g, "<s>$1</s>");
    result += `<strong class="title">${iconHtml}</strong>${titleAttr}${lineType}`; // アイコン付きタイトル
  } else {
    result += `<strong class="title">${iconHtml}</strong>${lineType}`; // アイコンだけ
  }
  return `<div class="${classAttr}">${lineType}` + result + `<div class="content">`;
 }
};

markdown_setting.renderer.rules.custom_block_content = function(tokens, idx) {
  const token = tokens[idx];
  return token.content;
};

markdown_setting.renderer.rules.custom_block_close = function(tokens, idx) {
  const token = tokens[idx];
  // 区切りは、markdown-itが「\s+」ならTabも可能！title中には区切り文字が入っていても構わないし結局、class title になる
  const classAttr = token.attrGet("class"); // 戻り値：null
  const titleAttr = token.attrGet("title"); // 戻り値：null
 if (classAttr === 'bden') {
    if (titleAttr?.replace(/:$/, '').toLowerCase() !== 'mylist') {
  const value = `</div>${lineType}<div id="iam${agent3sNum}" hidden>9999</div>${lineType}`;
  agent3sNum++;
  return value;
    } else {
  return "";
    }
 } else {
//return '</div>\n</div>\n';
  return `</div>${lineType}</div>${lineType}`;
 }
};

// プラグイン登録
markdown_setting.use(customBlockPlugin);

const el = document.querySelector('.js-markdown-zero');

let markdown_text = el.textContent;

const lineType = markdown_text.match(/\r\n|\r|\n/)?.[0] ?? "\n";

// HTMLパーサーには、pre 要素の開始タグ直後にある最初の改行を無視するルールがある！コードブロック内の<pre>${lineType}は既存のlanguageでも同様∴気にしない
//markdown_text = markdown_text.replace(/(<pre(?:\s+[^>]*)?>)\r?\n/, '$1');
markdown_text = markdown_text.replace(/(<pre(?:\s+[^>]*)?>)(?:\r\n|\r|\n)/, '$1');

let numberLinkCard = 0;
let valueLinkCard = new Map();
markdown_text = convertLinkCard(markdown_text,markdown_setting);
markdown_text = convertContainers(markdown_text,markdown_setting);

//console.log("mae[" + markdown_text + "]");
let markdown_html = renderExceptCodeBlocksUseTag(markdown_setting, markdown_text);
const editor = document.querySelector('.wrappedit-editer');
editor.innerHTML = markdown_html;
//console.log("ato[" + markdown_html + "]");
// HTMLをDOMに反映した直後にハイライトを適用
Prism.highlightAll();

// 以下、非同期
valueLinkCard.forEach(function(value, key) {
//alert('[' + key + ']');	// output0
//alert('[' + value + ']');	// https://www.yahoo.co.jp/
  showCards(value).then(function(result) {
//alert('存在確認=' + markdown_html.includes(key));

const p = [...document.querySelectorAll("p")]
    .find(el => el.textContent.trim() === key);

if (p) {
    p.insertAdjacentHTML("afterend", result);
    p.remove();
}
//console.log("ato[" + markdown_html + "]");

/* 代入だと、agentstsのDOMが上書きで壊れる！
    markdown_html = markdown_html.replace("<p>" + key + "</p>", result);
    editor.innerHTML = markdown_html;
    // 非同期OGP反映後にもハイライト
    Prism.highlightAll();
*/
  }).catch(function(error) {
    console.error('OGP取得エラー:', error);
  })
});

function convertLinkCard(text,md) {
  // リンクカード
  text = text.replace(/(?<=^$\r?\n)https?:\/\/[^\r\n\t]+(?=\r?\n\r?\n)/gm, (line) => { // PHPでエラーになる入力例(https://localhost) // 連続改行を避けた…１改行での後方一致「(?<=」に拘った条件！０長改行は目的位置(http...)を過ぎているので、後方と言う
//alert('[' + line + ']');
    valueLinkCard.set('output' + numberLinkCard, line);
    numberLinkCard++;
    return 'output' + (numberLinkCard - 1);
  });
  return text;
}

function convertContainers(text,md) {
//const lines = text.split(/\r\n|\r|\n/);
  const lines = text.split(lineType);

  let result = '';
  let isPrism = 0;
  let pis = '';     // [ ]{4,}?|[\t]{1,}
  let suuBQ = 0;

  lines.forEach(line => {
    if(pis.length > 0) { let regex = new RegExp(`^` + pis, "g"); line = line.replace(regex, ''); }

    let url = '';
    url = line.match(/\[((https?|ftp):\/\/[^\s]*)\]/i);
    if (url) {
      line = line.replace("[" + url[1] + "]", "[" + url[1] + "](" + url[1] + ")");  // [URL]
    }

    // 引用
/*
## 引用
> **ブロック要素の直下にインライン要素があると連結されます**
> ```
> 改行もこのように組み込まれる。
> 引用の中に別のMarkdownを使用することも可能です。
> ```
> 
> 改行もこのように組み込まれる。
引用の中に別のMarkdownを使用することも可能です。
*/
    if (line.match(/^&gt; &gt; /)) {
      if (suuBQ < 2) {                                   result += `${lineType}${lineType}<div>{{{BQ SINCE}}}</div>${lineType}${lineType}`;   } else
      if (2 < suuBQ) {                                   result += `${lineType}${lineType}<div>{{{BQ UNTIL}}}</div>${lineType}${lineType}`;   } suuBQ = 2;
    } else if (line.match(/^&gt; /)) {
      if (suuBQ < 1) {                                   result += `${lineType}${lineType}<div>{{{BQ SINCE}}}</div>${lineType}${lineType}`;   } else
      if (1 < suuBQ) {                                   result += `${lineType}${lineType}<div>{{{BQ UNTIL}}}</div>${lineType}${lineType}`;   } suuBQ = 1;
    } else {
      if (0 < suuBQ) { for (let i = 0; i < suuBQ; i++) { result += `${lineType}${lineType}<div>{{{BQ UNTIL}}}</div>${lineType}${lineType}`; } } suuBQ = 0;
    }
    line = line.replace(/^&gt; &gt; /, '').replace(/^&gt; /, '');

    // コードブロックの終了行 (```の行)
    if (line.trim() === '```') {
      if (isPrism > 0) { isPrism = 0; pis = '';
        result += `</code></pre></div>${lineType}`;
        return;
    } }

    // コードブロックの開始行 (言語とファイル名を取り出す)
const codeBlockMatchTmp = line.match(/```(\w+)$/);
if (codeBlockMatchTmp) {
      const language = codeBlockMatchTmp[1]; // 言語（例：java）

      if (aaa = line.match(/^([ ]{4,}?|[\t]{1,}?)```/)) { result = result.replace(new RegExp(`${lineType}$`), ''); pis = aaa[1]; } // インデント用(種類)
      result += `<div class="code-block">`; // コードブロックを囲む

      // 言語名を表示（オプション）
      result += `<div class="code-header">`;
      result += `<span class="language">${language}</span>`; // 言語名（例：java）
      result += `</div>`;

      result += `<pre class="language-${language}"><code>`; // コードブロック開始
      isPrism = 1;
      return; // 次の行に進む
} else {
    const codeBlockMatch = line.match(/```(\w+)\s*(\S+\.?\w*)$/);
    if (codeBlockMatch) {
      const language = codeBlockMatch[1]; // 言語（例：java）
      const fileName = codeBlockMatch[2]; // ファイル名（例：Hello.java）

      if (aaa = line.match(/^([ ]{4,}?|[\t]{1,}?)```/)) { result = result.replace(new RegExp(`${lineType}$`), ''); pis = aaa[1]; } // インデント用(種類 ファイル名)
      result += `<div class="code-block">`; // コードブロックを囲む

      // 言語名とファイル名を表示（オプション）
      result += `<div class="code-header">`;
      result += `<span class="language">${language}</span>`; // 言語名（例：java）
      result += `<span class="file-name">(${fileName})</span>`; // ファイル名（例：Hello.java）
      result += `</div>`;

      result += `<pre class="language-${language}"><code>`; // コードブロック開始
      isPrism = 1;
      return; // 次の行に進む
    }
}
    result += line + lineType;
  });
//console.log(result);
  return result;
}

/*
@n fence はしたい事を何でもやれている！以外をココで、補う
*/
function renderExceptCodeBlocksUseTag(md, content) { // 105行目で毎回必ず実行されるけど…
  const codeBlocks = [];
//console.log("content[" + content + "]");
//console.log("renderExceptCodeBlocksUseTag Start");

  // コードブロックの中身だけをプレースホルダーに置換(Prism用：インデント無関係)(黒背景 + インデント有)
  const tempContent = content.replace(/((?:<pre class=\"language\-[a-z]+\">|<pre>)<code>)([\s\S]*?)(<\/code><\/pre>)/g, (match, mae, code, ato) => { // (A Since)
    const placeholder = `ZA_CODEBLOCK${codeBlocks.length}_AZ`;
    code = code.replace(new RegExp(`^${lineType}`), '');
    code = code.replace(new RegExp(`${lineType}$`), '');
// added in 2026/04/22
/// code = code.replace(/&lt; (\/|)(.+?)&gt;/g, '&lt;$1$2&gt;');
// added in 2026/11/09
if (mae.startsWith('<pre>')) { // (B Since)
/*
@n console.log(markdown_setting.render('```${lineType}<head>test</head>${lineType}```'));
@n 
@n 入力値 == ``` ∴ パーサーで処理されるので、パーサーが勝手にHTMLエンティティ変換する ※if文(A)に入ってきそうで、実は入らない∴if文(B)を除外してもいい
@n 
*/
} else { // (B Until)
/*
@n console.log(markdown_setting.render('```html${lineType}<head>test</head>${lineType}```'));
@n 
@n 入力値 == 自作Tags(≠```html) ∴ タグ解釈されるので、自分で、置換する
@n 
*/
  code = escapeHtml(code);
}
// added in 2026/04/25
/// code = code.replace(/&lt;span&gt;/g, '<span>').replace(/&lt;\/span&gt;/g, '</span>');
// added in 2026/04/26
//  code = code.replace(/&amp;/g, '&'); // ↓済み
// Until
    codeBlocks.push(code); // 溜めるだけ
//console.log("BAKA coded[" + code + "]");
    return mae + placeholder + ato; // 返すのはZA_CODEBLOCK{番号}_AZ
  }); //(A Until)

  // Markdown をレンダリング
//console.log("BAKA mae[" + tempContent + "]");
  let renderedContent = md.render(tempContent);
//console.log("rendered all [" + renderedContent + "]");

  // ChatGPT) ブロック内では & は & のまま、&amp; は &amp; のまま記載するのが基本です。HTMLエンティティへの変換は不要です。
//renderedContent = renderedContent.replace(/&amp;/g, '&');
  // ↓↓↓厳密に言えばコードブロック内に限定すべき！Prismだけなら ZA_CODEBLOCK{番号}_AZ でできる↓↓↓
//renderedContent = renderedContent.replace(/&amp;lt;\/script&gt;/g, '&lt;/script>'); // 唯一ノ例外) htnlソース中の</script> は、HTMLパーサーに処理される ∴ &lt;/script> と書く必要がある
  // コードブロック内に限定
  const parser = new DOMParser();
  const doc = parser.parseFromString(renderedContent, 'text/html');
  doc.querySelectorAll('pre code').forEach(code => {
      code.innerHTML = code.innerHTML.replace(
          /&amp;lt;\/script&gt;/g,
          '&lt;/script>'
      );
  });
  renderedContent = doc.body.innerHTML;

  // プレースホルダーを元のコードブロックに戻す
  let finalContent = renderedContent;
  codeBlocks.forEach((block, i) => {
    const placeholder = `ZA_CODEBLOCK${i}_AZ`;
    finalContent = finalContent.replace(placeholder, block);
  });

  // コブ(タグを含む場合)ヲ置換させる…後置換
  finalContent = finalContent.replace(/<div>{{{BQ SINCE}}}<\/div>/g,  '<blockquote>');
  finalContent = finalContent.replace(/<div>{{{BQ UNTIL}}}<\/div>/g, '</blockquote>');

//console.log("renderExceptCodeBlocksUseTag End");
  return finalContent;
}

/*
@n 共通 + 基礎 ＝ いじらない
*/
function customBlockPlugin(md) {
  md.block.ruler.before('fence', 'custom_block', function(state, startLine, endLine, silent) {
    const startPos = state.bMarks[startLine] + state.tShift[startLine];
    const maxPos = state.eMarks[startLine];
    const line = state.src.slice(startPos, maxPos);

    // ;;;で始まらない行は無視
    if (!line.startsWith(';;;')) return false;

    // タイプ取得
    const startMatch = line.match(/^;;;(note|info|warning|alert|bden)(?: |)(.*?)$/);
    if (!startMatch) return false;

    if (silent) return true; // カスタムブロックなし

//console.log("customBlockPlugin Start");
    const type = startMatch[1];
    let  title = startMatch[2] || '';
    if (title) {
      let urln = '';
      urln = title.match(/\[(.*?)\]\(((https?|ftp):\/\/[^\s]*)\)/i);
      if (urln) {
        title = title.replace("[" + urln[1] + "](" + urln[2] + ")", md.renderInline("[" + urln[1] + "](" + urln[2] + ")"));
    } }

    // 開始トークン（カスタムブロックの開始）
    const tokenOpen = state.push('custom_block_open', 'div', 1);
    tokenOpen.attrs = [['class', type],['title', title]];
    tokenOpen.map = [startLine, startLine];

    // 閉じ行まで走査
    let nextLine = startLine + 1;
    while (nextLine < endLine) {
      const nextPos = state.bMarks[nextLine] + state.tShift[nextLine];
      const nextMax = state.eMarks[nextLine];
      const nextText = state.src.slice(nextPos, nextMax);
      if (nextText == ';;;') break;
      nextLine++;
    }

    const contentEndLine = nextLine;

    // コンテンツ行を処理（これをカスタムブロック内の内容として処理）
    let blockContent = '';
    for (let i = startLine + 1; i < contentEndLine; i++) {
      const contentStart = state.bMarks[i] /* + state.tShift[i]*/;
      const contentMax = state.eMarks[i];
      const content = state.src.slice(contentStart, contentMax);

      // カスタムブロックの中のコンテンツを1つの文字列として結合（ブロック要素として追加）
      blockContent += content + lineType;
    } blockContent = blockContent.trim();
    // 同種の間に空行入りで、リストに<p></p>入る件！「0 トップ 6」は <p style="margin-top: 0px; margin-bottom: 0px;">！必ず<p>は入る
//console.log("BBB[" + blockContent + "]");

    // コンテンツをブロック内に追加
    const tokenContent = state.push('custom_block_content', '', 0);
    tokenContent.content = md.render(blockContent);
//console.log("rendered ;;; [" + tokenContent.content + "]");
    tokenContent.map = [startLine + 1, contentEndLine];

    // 終了トークン（カスタムブロックの終了）
    const tokenClose = state.push('custom_block_close', 'div', -1);
    tokenClose.attrs = [['class', type],['title', title]];
    tokenClose.map = [nextLine, nextLine];

    state.line = nextLine + 1;
//console.log("customBlockPlugin End");
    return true;
  });
}

function escapeHtml(str) {
  return str
//  .replace(/&/g, '&amp;')
    .replace(/</g, '&lt;')
    .replace(/>/g, '&gt;')
    .replace(/"/g, '&quot;')
    .replace(/'/g, '&#39;');
}
