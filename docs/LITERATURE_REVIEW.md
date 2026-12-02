# Literature Review (draft)

> Draft for the "Literature Review" chapter of the report. It contains no measurement from our own experiment.
> Notes on how each source was checked are at the end and must be removed before submission.

## 1. Scope

TableFlow shows the state of restaurant tables to staff who need to see changes quickly. A change is made by one person and must appear on another person's screen. This chapter reviews three ways of delivering such a change to a browser: reloading the whole page, requesting data with the Fetch API, and long polling. It also reviews how the three metrics required by the assignment (network payload size, Time to First Byte and DOM update behavior) are defined, because an unclear definition would make the comparison meaningless.

## 2. Full-page reload

`Location.reload()` "reloads the current URL, like the Refresh button" [1]. The browser requests the document again and builds a new page from the response, so state that existed only in the old document, such as keyboard focus or text in an input, is not guaranteed to survive.

A reload does not mean that every file is transferred again. HTTP allows a stored response to be reused, and a cache may assign a heuristic expiration time when the server gives no explicit one [2, §4.2.2]. When a stored response cannot be used directly, the cache can validate it with a conditional request [2, §4.3]. If the resource has not changed, the server answers 304 (Not Modified), which "cannot contain content or trailers" [3, §15.4.5]. A response marked `no-store` must not be stored or reused at all [2, §5.2.2.5]. The cost of a reload therefore depends on the cache policy of the document and of each subresource, and an experiment has to state that policy.

The strength of this approach is simplicity: the server renders HTML and no client-side state has to be synchronized. Its weakness is that it is triggered only by the user or by a timer, and that it repeats work unrelated to the data that changed.

## 3. Asynchronous requests with Fetch

Ajax is a technique in which a web application makes asynchronous HTTP requests and uses the new content to update the relevant parts of the page without a full page load; the Fetch API is now considered more suitable than `XMLHttpRequest` for modern applications [4]. Only the data is requested, and the script decides which elements to change.

This moves responsibility to the client. A `fetch()` promise "does not reject if the server responds with HTTP status codes that indicate errors", so the application must check `Response.ok` or the status itself [5]. Requests can also finish out of order, and an old response must not overwrite a newer one. GET is defined as a safe method [3, §9.2.1], which makes it appropriate for reading a snapshot, while state changes need a different method.

Fetch alone is still a pull technique: the browser does not learn about a change until it asks. Asking periodically is what RFC 6202 calls short polling, in which each request "attempts to 'pull' any available events or data" and receives an empty response when there is none [6, §2.1].

## 4. Long polling

In long polling the server responds "only when a particular event, status, or timeout has occurred" [6, §2.1]. The client then sends the next request, either immediately or after a pause. RFC 6202 is an Informational document that lists the known issues of this mechanism [6, §2.2, §5.5, §5.6]:

- **Header overhead.** Each poll is a complete HTTP exchange, so for small, infrequent messages "the headers can represent a large percentage of the data transmitted".
- **Latency.** The average latency is close to one network transit, but the maximum is "over three network transits", because an event that occurs just after a response has to wait for the next request.
- **Allocated resources.** Each waiting client holds a TCP connection and an HTTP request.
- **Timeouts.** Timeouts of up to 120 seconds have worked in experiments, "but generally 30 seconds is a safer value", because intermediaries may close idle requests.
- **Caching.** Caching should be intentionally suppressed for long poll requests and responses.

Bozdag, Mesbah and van Deursen compared pull with a push solution for Ajax based on long polling (the Bayeux protocol on Jetty), with 100 to 1000 simulated clients [7]. Trip time was at most 1,750 ms with push and up to 25 seconds with pull. They conclude that "if we want high data coherence and high network performance, we should choose the push approach", but that server application CPU usage was seven times higher than with pull, and that the server started to saturate at 350–500 users. They also observe that pull performs well only if the pull interval equals the publish interval, which "is rarely static and predictable". Two limits matter when reading these numbers: the hardware and server software date from 2007, and the authors state that implementation issues in Jetty 6.1.2 might explain part of the CPU usage.

WebSocket is the usual alternative for server push. Pimentel and Nickerson measured one-way latency of sensor data sent at 4 Hz and compared WebSocket with HTTP polling and long polling [8]. WebSocket is outside the scope of our implementation, because the assignment allows either long polling or WebSockets and our server is plain PHP on Apache.

## 5. Critical comparison

| Criterion | Full-page reload | Fetch on demand | Long polling |
|---|---|---|---|
| Who starts the update | User or timer | User or timer | Server, when an event occurs |
| Data requested | Document, plus subresources that are not served from cache | One JSON snapshot | One event response, then one JSON snapshot (our design) |
| Detects a change by itself | No | No | Yes |
| Cost when nothing changes | A useless reload for each refresh | A useless request for each refresh | A held connection and one empty response per timeout |
| Client state (focus, scroll, input) | Not guaranteed | Kept if the script updates in place | Kept if the script updates in place |
| Client complexity | Lowest | Medium: errors, stale responses | Highest: cursor, reconnection, duplicate events, session end |
| Server resources | Short request | Short request | One open request per waiting client |
| Failure mode | Browser error page | Must be handled in script | Must be handled in script, including lost or repeated events |

No approach dominates. Reload and Fetch are cheap while nobody is asking, but their data is only as fresh as the last request. Long polling makes freshness independent of the user, and pays for it with held connections and with more complex failure handling. The literature reviewed here measures latency, network traffic and server load; in our reading, [7] reports neither a full-page reload baseline nor the effect of each technique on the DOM. This is the part our experiment adds.

## 6. Definitions used for measurement

**Network payload.** Resource Timing does not expose the real header size. Its `transferSize` returns 0 for a response from the local cache, 300 for a validated response, and otherwise the encoded body size plus 300, where the constant "replaces exposing the total byte size of the HTTP headers" [9, §3.4]. It can classify a response, but it is not a measurement of transferred bytes. The payload therefore has to come from the browser's Network panel or a HAR export. The sanitized export excludes the `Cookie`, `Set-Cookie` and `Authorization` headers [10].

**Time to First Byte.** web.dev defines TTFB for a navigation as a sum of phases that includes redirects, DNS lookup and connection setup [11], whereas the "Waiting (TTFB)" phase in Chrome DevTools covers the wait for the first byte, including one round trip and the server's preparation time [10]. The two are not interchangeable. We use `responseStart − requestStart` per request, so connection setup is excluded and reported separately. For long polling this interval also contains the time during which the server deliberately holds the request, so it must not be compared directly with the TTFB of a document or of a Fetch snapshot.

**DOM update behavior.** `MutationObserver` can "watch for changes being made to the DOM tree" [12]. It belongs to one document, so it cannot observe a reload from before to after; whether the document was replaced has to be recorded separately.

## 7. Implications for TableFlow

1. All three pages must use the same snapshot query and the same markup, and the two script-driven pages must use the same rendering function. Otherwise the experiment would compare implementations instead of approaches.
2. The long polling timeout is 20 seconds, below the 30 seconds suggested by RFC 6202, and responses are sent with `no-store`.
3. PHP locks session data so that only one script can operate on a session at a time [13]. The waiting request must close the session first, otherwise it would block every other request of the same user.
4. Our server checks the event table at most every 250 ms while a request is held. This is long polling for the browser but short polling for the database, so server-side detection latency and query load are part of its cost.
5. An event and the business change it describes are written in one transaction, after locking the affected row with `SELECT ... FOR UPDATE`, whose locks are released on commit or rollback [14]. A rolled-back change therefore cannot produce an event.

## 8. Expectations to be tested

These are hypotheses derived from the literature, not results. They may be rejected by our data.

- **H1.** With a warm cache, a reload transfers more bytes per update than a Fetch of the same data, mainly because of the HTML document.
- **H2.** Per update, long polling transfers more bytes than Fetch, because it adds an event response to the same snapshot.
- **H3.** When nothing changes, the total cost of each approach over a fixed window depends on the refresh interval for Reload and Fetch, and on the timeout for long polling.
- **H4.** Fetch and long polling show the same DOM update behavior, since they share one rendering function, while a reload replaces the document.
- **H5.** Long polling shows a change without user action. Its detection delay includes the server's checking interval.

## References

[1] MDN contributors, "Location: reload() method," MDN Web Docs, last modified 21 Mar. 2024. [Online]. Available: https://developer.mozilla.org/en-US/docs/Web/API/Location/reload

[2] R. Fielding, M. Nottingham, and J. Reschke, Eds., "HTTP Caching," RFC 9111, STD 98, June 2022. [Online]. Available: https://www.rfc-editor.org/rfc/rfc9111.txt

[3] R. Fielding, M. Nottingham, and J. Reschke, Eds., "HTTP Semantics," RFC 9110, STD 97, June 2022. [Online]. Available: https://www.rfc-editor.org/rfc/rfc9110.txt

[4] MDN contributors, "Ajax," MDN Web Docs Glossary, last modified 11 July 2025. [Online]. Available: https://developer.mozilla.org/en-US/docs/Glossary/AJAX

[5] MDN contributors, "Window: fetch() method," MDN Web Docs, last modified 16 Dec. 2025. [Online]. Available: https://developer.mozilla.org/en-US/docs/Web/API/Window/fetch

[6] S. Loreto, P. Saint-Andre, S. Salsano, and G. Wilkins, "Known Issues and Best Practices for the Use of Long Polling and Streaming in Bidirectional HTTP," RFC 6202, Apr. 2011. [Online]. Available: https://www.rfc-editor.org/rfc/rfc6202.txt

[7] E. Bozdag, A. Mesbah, and A. van Deursen, "A Comparison of Push and Pull Techniques for AJAX," in *2007 9th IEEE International Workshop on Web Site Evolution*, Paris, France, Oct. 2007, pp. 15–22, doi: 10.1109/WSE.2007.4380239. Text consulted: Tech. Rep. TUD-SERG-2007-016a, arXiv:0706.3984.

[8] V. Pimentel and B. G. Nickerson, "Communicating and Displaying Real-Time Data with WebSocket," *IEEE Internet Computing*, vol. 16, no. 4, pp. 45–53, July 2012, doi: 10.1109/MIC.2012.64.

[9] Y. Weiss and N. Rosenthal, Eds., "Resource Timing," W3C Editor's Draft, 30 Nov. 2026. [Online]. Available: https://w3c.github.io/resource-timing/

[10] K. Basques and S. Emelianova, "Network features reference," Chrome for Developers. [Online]. Available: https://developer.chrome.com/docs/devtools/network/reference

[11] B. Pollard and J. Wagner, "Time to First Byte (TTFB)," web.dev, last updated 18 Nov. 2025. [Online]. Available: https://web.dev/articles/ttfb

[12] MDN contributors, "MutationObserver," MDN Web Docs, last modified 10 June 2025. [Online]. Available: https://developer.mozilla.org/en-US/docs/Web/API/MutationObserver

[13] The PHP Group, "session_write_close," PHP Manual. [Online]. Available: https://www.php.net/manual/en/function.session-write-close.php

[14] Oracle, "Locking Reads," MySQL 8.0 Reference Manual. [Online]. Available: https://dev.mysql.com/doc/refman/8.0/en/innodb-locking-reads.html

All online sources were accessed on 1 Dec. 2026.

---

## Verification notes (remove before submission)

| Source | How it was checked |
|---|---|
| [2], [3], [6] | RFC text opened with an AI-assisted fetch tool; quotations and section numbers come from that text |
| [7] | Full text of the technical report version read. Bibliographic data checked against Crossref. The IEEE version may differ in wording: compare the quotations if library access is available |
| [8] | **Only the bibliographic record and abstract were read.** We cite what was compared, not the findings. Read the paper before adding any result from it |
| [1], [4], [5], [10]–[14] | Page opened with the same tool. Titles of [10] and [11] should be checked in a browser |
| [9] | Editor's Draft, which may change. The published W3C page refused automated access, so check its current status in a browser |

Every team member must open the cited pages and confirm each quotation before the report is submitted.

Found but not cited, because they could not be read: J. J. Garrett, "Ajax: A New Approach to Web Applications" (2005), and E. Bozdag, A. Mesbah, and A. van Deursen, "Performance Testing of Data Delivery Techniques for AJAX Applications," *Journal of Web Engineering*, vol. 8, no. 4, 2009. Statements without a citation are the group's own reasoning or describe TableFlow's code.
