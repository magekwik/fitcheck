Recorded API exchanges for the platform reporters, replayed by `tests/Http/ReplayHttpClient.php`.
Request and response shapes follow the vendor API references named in docs/DECISIONS.md
(GitHub REST issue comments, GitLab Notes API, Bitbucket Code Insights and pull request comments).
Response bodies keep only the fields the reporters read. Tokens are fake. No test uses the network.
