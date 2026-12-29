# Algebraic expressions and equations

## Rules

- Use `numfunc` when equivalent expressions are valid. Name the variable and put any
  prefix such as `f(x) =` outside the box. Ask for an equation only if both sides belong in the box.
- The scorer compares values at test points. Ask for domain restrictions separately if they
  matter. Check an equivalent form and a changed sign or coefficient on every version.
- Give the field a short spoken label. Explain the algebra in words and math in SOLUTION,
  so the released feedback works without a graph.

## Question code

    $variables = "x"
    $answer = "2*x+4"
    $abstolerance = 0.00000001
    $readerlabel = "Expression in x"

- Here `2*(x+2)` should also score full credit. For a complete equation use these settings instead.

    $variables = "x,y"
    $answerformat = "equation"
    $answer = "y=2*x+4"
    $readerlabel = "Equation in x and y"
