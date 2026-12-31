<!doctype html>
<html lang="en">
<head>
<meta charset="utf-8"><meta name="viewport" content="width=device-width,initial-scale=1">
<meta name="description" content="Learn HTML step by step with simple examples, a live code editor, instant preview and practice exercises. Free HTML tutorial by BillKendra.">
<meta name="robots" content="index,follow">
<title>Learn HTML – Free HTML Tutorial with Live Editor | BillKendra</title>
<script async src="https://pagead2.googlesyndication.com/pagead/js/adsbygoogle.js?client=ca-pub-2855937003549868" crossorigin="anonymous"></script>
<style>
:root{--green:#176b4b;--ink:#17251f;--muted:#64736a;--line:#e2e9e2;--bg:#f6f8f5}*{box-sizing:border-box}body{margin:0;font:15px/1.65 Inter,system-ui,Segoe UI,sans-serif;color:var(--ink);background:#fff}a{color:var(--green);text-decoration:none}.top{height:62px;border-bottom:1px solid var(--line);display:flex;align-items:center;justify-content:space-between;padding:0 22px;position:sticky;top:0;background:#fffffff2;z-index:5}.brand{font-size:19px;font-weight:850;color:#17251f}.brand span{color:var(--green)}.top a:last-child{font-weight:700}.layout{display:grid;grid-template-columns:260px minmax(0,1fr);min-height:calc(100vh - 62px)}aside{border-right:1px solid var(--line);background:#f8faf7;padding:20px 14px;position:sticky;top:62px;height:calc(100vh - 62px);overflow:auto}aside h2{font-size:13px;text-transform:uppercase;letter-spacing:1px;color:#7a887f;padding:0 10px}.lesson-link{display:block;padding:9px 11px;border-radius:7px;color:#3d4c43;font-size:14px;margin:2px 0}.lesson-link.active,.lesson-link:hover{background:#e5f1e7;color:#145c3f;font-weight:750}.main{max-width:1100px;width:100%;padding:38px clamp(20px,5vw,65px) 70px;margin:auto}.crumb{font-size:12px;color:#879289;font-weight:700}.main h1{font-size:clamp(32px,5vw,45px);line-height:1.15;letter-spacing:-1.6px;margin:14px 0}.intro{color:var(--muted);font-size:17px;max-width:760px}.callout{background:#eef7ee;border-left:4px solid var(--green);padding:14px 17px;border-radius:7px;margin:22px 0}.main h2{font-size:25px;letter-spacing:-.5px;margin:28px 0 10px}.main p,.main li{color:#45554a}.codebox{background:#17251f;color:#e8f2e9;border-radius:10px;overflow:hidden;margin:18px 0}.codehead{display:flex;justify-content:space-between;align-items:center;padding:9px 14px;background:#24372c;color:#d7e5d8;font-size:12px}.codehead button,.actions button{border:0;border-radius:6px;padding:7px 11px;font-weight:750;cursor:pointer}.codehead button{background:#d8f0d9;color:#174a30}pre{padding:18px;margin:0;overflow:auto;font:13px/1.7 ui-monospace,Consolas,monospace;white-space:pre}.editor{border:1px solid var(--line);border-radius:11px;overflow:hidden;margin-top:30px}.editor-head{padding:12px 15px;background:#f2f6f1;font-weight:800}.editor textarea{width:100%;min-height:190px;border:0;resize:vertical;padding:16px;font:13px/1.6 ui-monospace,Consolas,monospace;outline:none}.actions{display:flex;gap:9px;padding:11px 14px;border-top:1px solid var(--line);flex-wrap:wrap}.actions button{background:var(--green);color:white}.actions .secondary{background:#eaf1ea;color:#284b35}.preview{width:100%;height:220px;border:0;background:white}.preview-wrap{border-top:1px solid var(--line)}.quiz{background:#f7f9f6;border:1px solid var(--line);border-radius:10px;padding:18px;margin:25px 0}.quiz label{display:block;margin:9px 0;color:#3e5044}.quiz button{margin-top:8px;background:#176b4b;color:white;border:0;border-radius:7px;padding:9px 14px;font-weight:750;cursor:pointer}.feedback{font-weight:750;margin-top:8px}.pager{display:flex;justify-content:space-between;gap:15px;margin-top:35px}.pager button{border:0;border-radius:8px;padding:12px 18px;background:#176b4b;color:white;font-weight:750;cursor:pointer}.pager button:disabled{opacity:.35;cursor:not-allowed}.footer{margin-top:45px;padding-top:20px;border-top:1px solid var(--line);font-size:12px;color:#829087}@media(max-width:760px){.layout{grid-template-columns:1fr}aside{position:static;height:auto;border-right:0;border-bottom:1px solid var(--line);padding:10px 14px;display:flex;gap:6px;overflow:auto;white-space:nowrap}aside h2{display:none}.lesson-link{display:inline-block;flex:none}.main{padding:28px 18px 50px}.top{padding:0 15px}}
</style></head>
<body>
<header class="top"><a class="brand" href="/">Bill<span>Kendra</span> <small style="font-size:12px;color:#829087;font-weight:600">/ Learn HTML</small></a><a href="/">← Back to website</a></header>
<div class="layout"><aside aria-label="HTML lessons"><h2>HTML Tutorial</h2><nav id="lessonNav"></nav></aside>
<main class="main"><div class="crumb">BILLKENDRA LEARNING · HTML TUTORIAL</div><h1 id="lessonTitle">Learn HTML</h1><p class="intro" id="lessonIntro">Learn how to create web pages with HTML, one step at a time. Read an example, edit the code and see the result instantly.</p><div id="lessonBody"></div>
<section class="editor"><div class="editor-head">Try it yourself · HTML Editor</div><textarea id="codeEditor" spellcheck="false" aria-label="HTML code editor"></textarea><div class="actions"><button id="runBtn" type="button">▶ Run code</button><button class="secondary" id="resetBtn" type="button">Reset example</button></div><div class="preview-wrap"><div class="codehead">Result preview <span>Safe preview</span></div><iframe class="preview" id="preview" title="HTML result preview" sandbox></iframe></div></section>
<div class="quiz"><strong>Quick check</strong><p id="quizQuestion"></p><div id="quizOptions"></div><button type="button" id="checkQuiz">Check answer</button><div class="feedback" id="quizFeedback" aria-live="polite"></div></div>
<div class="pager"><button id="prevBtn" type="button">← Previous</button><button id="nextBtn" type="button">Next lesson →</button></div>
<div class="footer">Free HTML lessons and hands-on practice by BillKendra. Examples are written for learning and can be edited in the browser.</div>
</main></div>
<script>
const lessons=[
{title:"HTML Introduction",intro:"HTML is the standard markup language used to structure content on web pages.",body:`<h2>What is HTML?</h2><p>HTML stands for <b>HyperText Markup Language</b>. It describes the structure of a page using elements such as headings, paragraphs, links and images.</p><div class="callout"><b>Remember:</b> HTML gives a page its structure. CSS controls its appearance, and JavaScript can add behaviour.</div><h2>A basic HTML document</h2><p>Most HTML pages start with a doctype declaration, followed by the html, head and body elements.</p>`,code:`<!doctype html>
<html lang="en">
<head>
  <title>My First Page</title>
</head>
<body>
  <h1>Hello, world!</h1>
  <p>This is my first web page.</p>
</body>
</html>`,q:"What does HTML stand for?",opts:["HyperText Markup Language","HighText Machine Language","Home Tool Markup Language"],a:0},
{title:"HTML Editors & Structure",intro:"Create a clean HTML document and understand the head and body sections.",body:`<h2>Document structure</h2><ul><li><code>&lt;!doctype html&gt;</code> tells the browser to use modern HTML.</li><li><code>&lt;head&gt;</code> contains page information, title and metadata.</li><li><code>&lt;body&gt;</code> contains the content visitors see.</li></ul><p>Save a page with the .html extension, then open it in a browser.</p>`,code:`<!doctype html>
<html lang="en">
<head>
  <meta charset="UTF-8">
  <meta name="viewport" content="width=device-width, initial-scale=1">
  <title>My Website</title>
</head>
<body>
  <h1>Welcome</h1>
  <p>My website starts here.</p>
</body>
</html>`,q:"Which element contains visible page content?",opts:["head","body","title"],a:1},
{title:"HTML Headings",intro:"Use headings to organise a page into clear sections.",body:`<h2>Six heading levels</h2><p>HTML provides headings from <code>&lt;h1&gt;</code> to <code>&lt;h6&gt;</code>. Use them in a logical order to describe the page outline, not just to make text look large.</p><div class="callout">Usually use one clear main heading, then use h2 and h3 for nested sections.</div>`,code:`<h1>My Learning Journal</h1>
<h2>HTML Basics</h2>
<h3>Headings</h3>
<p>Headings organise information.</p>
<h2>Next Topic</h2>
<p>Continue learning step by step.</p>`,q:"Which is the highest-level heading?",opts:["h6","h3","h1"],a:2},
{title:"HTML Paragraphs & Text",intro:"Add paragraphs, line breaks, emphasis and useful text structure.",body:`<h2>Text elements</h2><p>Use <code>&lt;p&gt;</code> for a paragraph, <code>&lt;strong&gt;</code> for important text and <code>&lt;em&gt;</code> for emphasis. Use <code>&lt;br&gt;</code> only when a line break is part of the content.</p>`,code:`<h1>About Me</h1>
<p>I am learning to build websites.</p>
<p><strong>Practice</strong> a little every day.</p>
<p>This word is <em>emphasised</em>.</p>
<p>First line<br>Second line</p>`,q:"Which element represents a paragraph?",opts:["<h1>","<p>","<br>"],a:1},
{title:"HTML Links",intro:"Connect pages and websites using anchor elements.",body:`<h2>Create a link</h2><p>The <code>&lt;a&gt;</code> element creates a hyperlink. Its <code>href</code> attribute specifies the destination. Use descriptive link text so visitors know where the link goes.</p><p>For links opening a new tab, use <code>target="_blank"</code> with <code>rel="noopener noreferrer"</code>.</p>`,code:`<h1>Useful Links</h1>
<p><a href="https://example.com">Visit Example</a></p>
<p><a href="#contact">Go to contact section</a></p>
<h2 id="contact">Contact</h2>
<p>Contact details go here.</p>`,q:"Which attribute gives a link its destination?",opts:["src","href","alt"],a:1},
{title:"HTML Images",intro:"Add images with a source and meaningful alternative text.",body:`<h2>The image element</h2><p>Use <code>&lt;img&gt;</code> with a <code>src</code> attribute for the image location and an <code>alt</code> attribute describing its meaning. Images are inline replaced elements and do not need a closing tag.</p><div class="callout">Good alt text helps people using screen readers and appears when an image cannot load.</div>`,code:`<h1>Nature</h1>
<img src="https://placehold.co/480x220?text=Sample+Image"
     alt="A sample landscape placeholder"
     width="480">
<p>This is a sample image.</p>`,q:"Which attribute provides alternative text?",opts:["title","href","alt"],a:2},
{title:"HTML Lists",intro:"Present related items as ordered or unordered lists.",body:`<h2>Two common list types</h2><p>An unordered list uses <code>&lt;ul&gt;</code> and shows bullets. An ordered list uses <code>&lt;ol&gt;</code> and numbers items. Each item belongs inside an <code>&lt;li&gt;</code> element.</p>`,code:`<h2>Things to learn</h2>
<ul>
  <li>HTML</li>
  <li>CSS</li>
  <li>JavaScript</li>
</ul>
<h2>Steps</h2>
<ol>
  <li>Write code</li>
  <li>Run the page</li>
  <li>Improve it</li>
</ol>`,q:"Which element creates a numbered list?",opts:["ul","ol","li"],a:1},
{title:"HTML Tables",intro:"Display structured data in rows and columns with accessible table markup.",body:`<h2>Table elements</h2><p>Use <code>&lt;table&gt;</code> for the table, <code>&lt;tr&gt;</code> for a row, <code>&lt;th&gt;</code> for a header cell and <code>&lt;td&gt;</code> for a data cell. Add a caption when it helps explain the table.</p>`,code:`<table border="1">
  <caption>Weekly study plan</caption>
  <tr><th>Day</th><th>Topic</th></tr>
  <tr><td>Monday</td><td>HTML</td></tr>
  <tr><td>Tuesday</td><td>CSS</td></tr>
</table>`,q:"Which element defines a table row?",opts:["td","tr","th"],a:1},
{title:"HTML Forms",intro:"Collect information with labels, inputs and buttons.",body:`<h2>Form basics</h2><p>Forms group controls for collecting information. Connect each <code>&lt;label&gt;</code> to an input using matching <code>for</code> and <code>id</code> values. This example is for learning; it does not send data to a server.</p>`,code:`<form>
  <label for="name">Your name:</label>
  <input id="name" name="name" type="text">
  <p>
    <label for="email">Email:</label>
    <input id="email" name="email" type="email">
  </p>
  <button type="button">Preview button</button>
</form>`,q:"Which attribute connects a label to an input?",opts:["for and id","src and alt","href and target"],a:0},
{title:"Semantic HTML & Next Steps",intro:"Use meaningful page elements and continue with CSS and JavaScript.",body:`<h2>Semantic elements</h2><p>Elements such as <code>&lt;header&gt;</code>, <code>&lt;nav&gt;</code>, <code>&lt;main&gt;</code>, <code>&lt;section&gt;</code>, <code>&lt;article&gt;</code> and <code>&lt;footer&gt;</code> describe the role of content. They make page structure clearer for people and tools.</p><h2>What to learn next</h2><ul><li>CSS for colours, spacing and responsive layouts.</li><li>JavaScript for interaction and dynamic behaviour.</li><li>Accessibility and search-friendly page structure.</li></ul>`,code:`<header>
  <h1>My Website</h1>
</header>
<nav>
  <a href="#about">About</a>
</nav>
<main>
  <section id="about">
    <h2>About this page</h2>
    <p>This page uses semantic HTML.</p>
  </section>
</main>
<footer>
  <p>Made while learning HTML.</p>
</footer>`,q:"Which element represents the main content?",opts:["main","footer","aside"],a:0}
];
let current=0;
const nav=document.getElementById('lessonNav');
function render(){const l=lessons[current];document.getElementById('lessonTitle').textContent=l.title;document.getElementById('lessonIntro').textContent=l.intro;document.getElementById('lessonBody').innerHTML=l.body;document.getElementById('codeEditor').value=l.code;document.getElementById('quizQuestion').textContent=l.q;document.getElementById('quizOptions').innerHTML=l.opts.map((o,i)=>'<label><input type="radio" name="quiz" value="'+i+'"> '+o.replace(/</g,'&lt;').replace(/>/g,'&gt;')+'</label>').join('');document.getElementById('quizFeedback').textContent='';document.getElementById('prevBtn').disabled=current===0;document.getElementById('nextBtn').disabled=current===lessons.length-1;nav.innerHTML=lessons.map((x,i)=>'<a class="lesson-link '+(i===current?'active':'')+'" href="#" data-i="'+i+'">'+(i+1)+'. '+x.title+'</a>').join('');}
function run(){document.getElementById('preview').srcdoc=document.getElementById('codeEditor').value;}
nav.addEventListener('click',e=>{const a=e.target.closest('[data-i]');if(a){e.preventDefault();current=Number(a.dataset.i);render();run();}});
document.getElementById('runBtn').addEventListener('click',run);document.getElementById('resetBtn').addEventListener('click',()=>{document.getElementById('codeEditor').value=lessons[current].code;run();});
document.getElementById('prevBtn').addEventListener('click',()=>{if(current>0){current--;render();run();}});
document.getElementById('nextBtn').addEventListener('click',()=>{if(current<lessons.length-1){current++;render();run();}});
document.getElementById('checkQuiz').addEventListener('click',()=>{const pick=document.querySelector('input[name="quiz"]:checked');const f=document.getElementById('quizFeedback');f.textContent=!pick?'Choose an answer first.':Number(pick.value)===lessons[current].a?'Correct! Well done.':'Not quite. Review the lesson and try again.';f.style.color=!pick?'#6b7280':Number(pick.value)===lessons[current].a?'#176b4b':'#a34b25';});
render();run();
</script></body></html>