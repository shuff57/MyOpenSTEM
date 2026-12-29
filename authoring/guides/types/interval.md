# Interval notation

## Rules

- Use `interval` for integer or decimal endpoints and `calcinterval` for endpoints that may
  be calculations. Ask for interval notation in one box. Name the quantity beside the box.
- A bracket includes the endpoint. A parenthesis excludes it. Type `-oo` and `oo` for
  infinities, always with parentheses. Join separate intervals with `U`.
- State in words which endpoints are included and why in SOLUTION. Keep that feedback
  out of labels, hints and the student graph. Test each finite endpoint with its bracket reversed.

## Question code

    $answer = "(-oo,-1]U[2,oo)"
    $abstolerance = 0
    $readerlabel = "Domain in interval notation"

- Use zero absolute tolerance for exact integer endpoints. If rounding is required, give
  the requested precision in the prompt and check the tolerance against neighboring values.
