import { createServer } from 'node:http';

const html = `<!doctype html>
<html lang="en">
  <head>
    <meta charset="utf-8">
    <title>CSS profile test</title>
    <style id="fixture-styles"></style>
  </head>
  <body><main class="probe active">CSS profile test</main></body>
</html>`;

const server = createServer((request, response) => {
    response.setHeader('Content-Type', 'text/html; charset=utf-8');
    response.end(html);
});

server.listen(0, '127.0.0.1', () => {
    console.log(server.address().port);
});
