const http = require('http');

http.get('http://localhost/clothing_factory/employees/employees_index.php', res => {
    let data = '';
    res.on('data', chunk => data += chunk);
    res.on('end', () => {
        console.log('Status code:', res.statusCode);
        console.log('HTML length:', data.length);
        const matches = data.match(/class=["'][^"']*(?:alert-danger|alert-error|\berror\b)[^"']*["']/gi);
        console.log('Matches for error classes:', matches);

        // Also check if there are any forms with class or id containing error
        const pError = data.match(/<[^>]+class=["'][^"']*\berror\b[^"']*["'][^>]*>/gi);
        console.log('All elements with class error:', pError);
    });
});
